<?php

use App\Models\EmailPixel;
use App\Models\EmailPixelOpen;
use App\Models\Setting;
use App\Models\User;
use App\Support\UserAgentInfo;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->artisan('migrate', ['--path' => [
        'database/migrations/0001_01_01_000000_create_users_table.php',
        'database/migrations/2026_07_02_143812_add_two_factor_columns_to_users_table.php',
        'database/migrations/2026_11_27_100000_create_email_pixel_tables.php',
    ]]);

    // Tablas mínimas que tocan el layout del admin y las rutas por slug (las migraciones reales usan sintaxis de MySQL).
    foreach (['contact_messages', 'event_contacts'] as $table) {
        Schema::create($table, function (\Illuminate\Database\Schema\Blueprint $t) {
            $t->id();
            $t->timestamp('leido')->nullable();
        });
    }
    Schema::create('categories', function (\Illuminate\Database\Schema\Blueprint $t) {
        $t->id();
        $t->string('slug')->nullable();
    });
});

/** Envía un correo HTML de prueba con el mailer "array" (los eventos de envío sí se disparan). */
function sendTestHtml(string $html = '<html><body><p>Hola</p></body></html>'): void
{
    Mail::html($html, function ($m) {
        $m->from('ventas@capetillo.mx', 'Capetillo Producciones')
            ->to('cliente@ejemplo.com', 'Cliente Uno')
            ->cc('copia@ejemplo.com')
            ->bcc('oculta@ejemplo.com')
            ->subject('Cotización de prueba');
    });
}

function sentMessages(): array
{
    return Mail::mailer()->getSymfonyTransport()->messages()->all();
}

function pixelToken(): string
{
    return EmailPixel::firstOrFail()->token;
}

function newUser(): User
{
    return User::forceCreate(['name' => 'Admin', 'email' => 'admin@test.mx', 'password' => bcrypt('secret-123')]);
}

// ---------------------------------------------------------------- Inyección

it('agrega el pixel a un correo HTML y registra remitente, destinatarios, copias y asunto', function () {
    sendTestHtml();

    $pixel = EmailPixel::firstOrFail();

    expect($pixel->source)->toBe('system')
        ->and($pixel->subject)->toBe('Cotización de prueba')
        ->and($pixel->from_email)->toBe('ventas@capetillo.mx')
        ->and($pixel->from_name)->toBe('Capetillo Producciones')
        ->and($pixel->to)->toBe([['email' => 'cliente@ejemplo.com', 'name' => 'Cliente Uno']])
        ->and($pixel->cc[0]['email'])->toBe('copia@ejemplo.com')
        ->and($pixel->bcc[0]['email'])->toBe('oculta@ejemplo.com')
        ->and($pixel->sent_at)->not->toBeNull()
        ->and($pixel->token)->toHaveLength(40);

    $html = sentMessages()[0]->getOriginalMessage()->getHtmlBody();
    expect($html)->toContain("/px/{$pixel->token}.gif")
        ->and($html)->toContain('<p>Hola</p>')
        ->and(strpos($html, '/px/'))->toBeLessThan(strpos($html, '</body>')); // el pixel va antes de cerrar el body
});

it('con el interruptor apagado los correos nuevos salen sin pixel ni registro', function () {
    Setting::set(EmailPixel::SETTING_ENABLED, false);

    sendTestHtml();

    expect(EmailPixel::count())->toBe(0)
        ->and(sentMessages())->toHaveCount(1)
        ->and(sentMessages()[0]->getOriginalMessage()->getHtmlBody())->not->toContain('/px/');
});

it('no toca los correos de solo texto', function () {
    Mail::raw('Hola en texto plano', fn ($m) => $m->to('cliente@ejemplo.com')->subject('Texto'));

    expect(EmailPixel::count())->toBe(0)->and(sentMessages())->toHaveCount(1);
});

it('un fallo del rastreo nunca impide que el correo se envíe', function () {
    Schema::drop('email_pixel_opens');
    Schema::drop('email_pixels'); // el listener fallará al insertar

    sendTestHtml();

    expect(sentMessages())->toHaveCount(1);
});

it('agrega el pixel al final si el HTML no tiene </body>', function () {
    sendTestHtml('<p>Sin body</p>');

    expect(sentMessages()[0]->getOriginalMessage()->getHtmlBody())->toContain('/px/' . pixelToken());
});

// ---------------------------------------------------------------- Endpoint

it('registra la apertura con IP, fecha y dispositivo y devuelve un GIF', function () {
    sendTestHtml();
    $token = pixelToken();

    $response = $this->withHeaders([
        'User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1',
    ])->withServerVariables(['REMOTE_ADDR' => '201.141.10.20'])->get("/px/{$token}.gif");

    $response->assertOk()->assertHeader('Content-Type', 'image/gif');
    expect(substr($response->getContent(), 0, 3))->toBe('GIF')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->has('Set-Cookie'))->toBeFalse(); // sin sesión ni cookies

    $pixel = EmailPixel::firstOrFail();
    $open = EmailPixelOpen::firstOrFail();

    expect($pixel->opens_count)->toBe(1)
        ->and($pixel->first_opened_at)->not->toBeNull()
        ->and($open->ip)->toBe('201.141.10.20')
        ->and($open->device)->toBe('mobile')
        ->and($open->os)->toBe('iOS')
        ->and($open->kind)->toBe('direct');
});

it('devuelve el mismo GIF para tokens desconocidos sin registrar nada', function () {
    $this->get('/px/' . str_repeat('a', 40) . '.gif')->assertOk()->assertHeader('Content-Type', 'image/gif');

    expect(EmailPixelOpen::count())->toBe(0);
});

it('con el registro apagado el pixel carga pero no guarda datos', function () {
    sendTestHtml();
    Setting::set(EmailPixel::SETTING_RECORDING, false);

    $this->get('/px/' . pixelToken() . '.gif')->assertOk();

    expect(EmailPixelOpen::count())->toBe(0)->and(EmailPixel::firstOrFail()->opens_count)->toBe(0);
});

it('limita el detalle guardado por pixel pero sigue contando', function () {
    sendTestHtml();
    $pixel = EmailPixel::firstOrFail();

    EmailPixelOpen::insert(array_fill(0, EmailPixel::OPENS_STORED_LIMIT, [
        'email_pixel_id' => $pixel->id, 'opened_at' => now(), 'kind' => 'direct',
    ]));

    $this->get("/px/{$pixel->token}.gif")->assertOk();

    expect(EmailPixelOpen::count())->toBe(EmailPixel::OPENS_STORED_LIMIT)
        ->and($pixel->fresh()->opens_count)->toBe(1);
});

it('rechaza tokens con formato inválido', function () {
    $this->get('/px/corto.gif')->assertNotFound();
});

// ---------------------------------------------------------------- Analizador

it('identifica proxies, robots y navegadores', function () {
    expect(UserAgentInfo::parse('Mozilla/5.0 (Windows NT 5.1; rv:11.0) Gecko Firefox/11.0 (via ggpht.com GoogleImageProxy)', '66.249.1.1'))
        ->toMatchArray(['kind' => 'proxy', 'browser' => 'Gmail']);

    expect(UserAgentInfo::parse('Mozilla/5.0 (Macintosh)', '17.58.1.1'))
        ->toMatchArray(['kind' => 'proxy', 'browser' => 'Apple Mail']);

    expect(UserAgentInfo::parse('Mozilla/5.0 (compatible; Proofpoint)', '1.1.1.1')['kind'])->toBe('automated');
    expect(UserAgentInfo::parse('', '1.1.1.1')['kind'])->toBe('automated');

    expect(UserAgentInfo::parse('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36', '1.1.1.1'))
        ->toMatchArray(['kind' => 'direct', 'device' => 'desktop', 'os' => 'Windows', 'browser' => 'Chrome']);
});

// ---------------------------------------------------------------- Panel

it('el panel exige iniciar sesión', function () {
    $this->get('/admin/email-pixels')->assertRedirect();
    $this->post('/admin/email-pixels', [])->assertRedirect();
});

it('genera un pixel manual con destinatarios, copias y devuelve el código', function () {
    $this->actingAs(newUser());

    $this->post('/admin/email-pixels', [
        'subject' => 'Cotización boda García',
        'from_email' => 'ventas@capetillo.mx',
        'to' => 'Ana Pérez <ana@cliente.com>; luis@cliente.com',
        'cc' => 'jefe@cliente.com',
        'bcc' => '',
        'notes' => 'Enviado desde Gmail',
    ])->assertRedirect();

    $pixel = EmailPixel::firstOrFail();
    expect($pixel->source)->toBe('manual')
        ->and($pixel->to)->toBe([
            ['email' => 'ana@cliente.com', 'name' => 'Ana Pérez'],
            ['email' => 'luis@cliente.com', 'name' => null],
        ])
        ->and($pixel->created_by)->not->toBeNull()
        ->and($pixel->sent_at)->toBeNull();

    $this->get("/admin/email-pixels/{$pixel->id}")
        ->assertOk()
        ->assertSee("/px/{$pixel->token}.gif", false)
        ->assertSee('Cotización boda García');
});

it('valida los correos del pixel manual', function () {
    $this->actingAs(newUser());

    $this->post('/admin/email-pixels', ['subject' => 'X', 'to' => 'no-es-correo'])->assertSessionHasErrors('to');
    $this->post('/admin/email-pixels', ['subject' => 'X', 'to' => 'ok@ejemplo.com', 'cc' => 'roto@'])->assertSessionHasErrors('cc');

    expect(EmailPixel::count())->toBe(0);
});

it('el listado filtra por estado y por destinatario', function () {
    $this->actingAs(newUser());
    sendTestHtml();
    $opened = EmailPixel::firstOrFail();
    $opened->forceFill(['opens_count' => 2])->save();

    $this->get('/admin/email-pixels?status=opened')->assertOk()->assertSee('Cotización de prueba');
    $this->get('/admin/email-pixels?status=unopened')->assertOk()->assertDontSee('Cotización de prueba');
    $this->get('/admin/email-pixels?search=cliente@ejemplo.com')->assertOk()->assertSee('Cotización de prueba');
});

it('guarda los interruptores desde el panel', function () {
    $this->actingAs(newUser());

    $this->post('/admin/email-pixels/settings', [])->assertRedirect(); // checkboxes sin marcar = apagado

    expect(Setting::bool(EmailPixel::SETTING_ENABLED, true))->toBeFalse()
        ->and(Setting::bool(EmailPixel::SETTING_RECORDING, true))->toBeFalse();

    $this->post('/admin/email-pixels/settings', ['enabled' => '1', 'recording' => '1']);

    expect(Setting::bool(EmailPixel::SETTING_ENABLED))->toBeTrue()
        ->and(Setting::bool(EmailPixel::SETTING_RECORDING))->toBeTrue();
});

it('elimina el detalle antiguo de aperturas', function () {
    $this->actingAs(newUser());
    sendTestHtml();
    $pixel = EmailPixel::firstOrFail();
    EmailPixelOpen::insert([
        ['email_pixel_id' => $pixel->id, 'opened_at' => now()->subDays(400), 'kind' => 'direct'],
        ['email_pixel_id' => $pixel->id, 'opened_at' => now()->subDays(2), 'kind' => 'direct'],
    ]);

    $this->post('/admin/email-pixels/prune', ['days' => 365])->assertRedirect();

    expect(EmailPixelOpen::count())->toBe(1);
});

// ---------------------------------------------------------------- IPs internas

it('marca como «IP interna» las aperturas desde tu IP actual y desde las guardadas', function () {
    $this->actingAs(newUser());
    sendTestHtml();
    $pixel = EmailPixel::firstOrFail();

    // 127.0.0.1 es la IP con la que el panel ve tu petición en las pruebas
    EmailPixelOpen::insert([
        ['email_pixel_id' => $pixel->id, 'opened_at' => now(), 'ip' => '127.0.0.1', 'kind' => 'direct'],
        ['email_pixel_id' => $pixel->id, 'opened_at' => now(), 'ip' => '189.10.20.30', 'kind' => 'direct'],
        ['email_pixel_id' => $pixel->id, 'opened_at' => now(), 'ip' => '201.5.5.5', 'kind' => 'direct'],
    ]);
    Setting::set(EmailPixel::SETTING_INTERNAL_IPS, "189.10.20.30\n");

    $this->get("/admin/email-pixels/{$pixel->id}")
        ->assertOk()
        ->assertSee('Prueba (IP interna)')
        ->assertSee('El correo fue abierto');
});

it('el listado cuenta las aperturas internas', function () {
    $this->actingAs(newUser());
    sendTestHtml();
    $pixel = EmailPixel::firstOrFail();
    $pixel->forceFill(['opens_count' => 2, 'last_opened_at' => now()])->save();
    EmailPixelOpen::insert([
        ['email_pixel_id' => $pixel->id, 'opened_at' => now(), 'ip' => '127.0.0.1', 'kind' => 'direct'],
        ['email_pixel_id' => $pixel->id, 'opened_at' => now(), 'ip' => '201.5.5.5', 'kind' => 'direct'],
    ]);

    $this->get('/admin/email-pixels')->assertOk()->assertSee('✓ Abierto');
});

it('guarda la lista de IPs internas y agrega la IP actual', function () {
    $this->actingAs(newUser());

    $this->post('/admin/email-pixels/internal-ips', ['internal_ips' => "189.10.20.30, 2001:db8::1", 'add_current' => '1'])
        ->assertRedirect();

    expect(EmailPixel::savedInternalIps())->toBe(['189.10.20.30', '2001:db8::1', '127.0.0.1']);
});

it('rechaza IPs con formato inválido', function () {
    $this->actingAs(newUser());

    $this->post('/admin/email-pixels/internal-ips', ['internal_ips' => '189.10.20.30 no-es-ip'])
        ->assertSessionHasErrors('internal_ips');

    expect(EmailPixel::savedInternalIps())->toBe([]);
});
