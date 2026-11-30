<?php

namespace App\Http\Controllers;

use App\Models\EmailPixel;
use App\Models\EmailPixelOpen;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AdminEmailPixelController extends Controller
{
    public function index(Request $request)
    {
        $query = EmailPixel::query()->latest();

        if ($search = trim((string) $request->input('search'))) {
            $query->where('search_text', 'like', '%' . mb_strtolower($search) . '%');
        }

        if ($request->filled('source') && in_array($request->input('source'), ['system', 'manual'], true)) {
            $query->where('source', $request->input('source'));
        }

        match ($request->input('status')) {
            'opened' => $query->where('opens_count', '>', 0),
            'unopened' => $query->where('opens_count', 0),
            'unsent' => $query->where('source', 'system')->whereNull('sent_at'),
            default => null,
        };

        $internalIps = EmailPixel::internalIps($request->ip());

        $pixels = $query
            ->withCount(['opens as internal_opens_count' => fn ($q) => $q->whereIn('ip', $internalIps)])
            ->paginate(20)
            ->withQueryString();

        $total = EmailPixel::count();
        $opened = EmailPixel::where('opens_count', '>', 0)->count();

        return view('admin.email-pixels.index', [
            'pixels' => $pixels,
            'stats' => [
                'total' => $total,
                'opened' => $opened,
                'unopened' => $total - $opened,
                'rate' => $total > 0 ? round($opened / $total * 100) : 0,
                'opens' => EmailPixelOpen::count(),
            ],
            'enabled' => Setting::bool(EmailPixel::SETTING_ENABLED, true),
            'recording' => Setting::bool(EmailPixel::SETTING_RECORDING, true),
            'currentIp' => $request->ip(),
            'savedIps' => EmailPixel::savedInternalIps(),
        ]);
    }

    public function create()
    {
        return view('admin.email-pixels.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'from_email' => ['nullable', 'email', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:255'],
            'to' => ['required', 'string', 'max:2000'],
            'cc' => ['nullable', 'string', 'max:2000'],
            'bcc' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $to = $this->parseAddresses($data['to'], 'to');
        $cc = $this->parseAddresses($data['cc'] ?? '', 'cc');
        $bcc = $this->parseAddresses($data['bcc'] ?? '', 'bcc');

        if ($to === []) {
            throw ValidationException::withMessages(['to' => 'Indica al menos un destinatario.']);
        }

        $pixel = EmailPixel::create([
            'source' => 'manual',
            'subject' => $data['subject'],
            'from_email' => $data['from_email'] ?? null,
            'from_name' => $data['from_name'] ?? null,
            'to' => $to,
            'cc' => $cc,
            'bcc' => $bcc,
            'search_text' => EmailPixel::buildSearchText($data['from_email'] ?? null, $data['subject'], $to, $cc, $bcc),
            'notes' => $data['notes'] ?? null,
            'created_by' => auth()->id(),
        ]);

        return redirect()->route('admin.email-pixels.show', $pixel)
            ->with('status', 'Pixel generado. Copia el código y pégalo en el HTML de tu correo.');
    }

    public function show(Request $request, EmailPixel $emailPixel)
    {
        $emailPixel->load(['creator', 'related']);
        $opens = $emailPixel->opens()->get();

        return view('admin.email-pixels.show', [
            'pixel' => $emailPixel,
            'opens' => $opens,
            'internalIps' => EmailPixel::internalIps($request->ip()),
            'currentIp' => $request->ip(),
        ]);
    }

    public function destroy(EmailPixel $emailPixel)
    {
        $emailPixel->delete();

        return redirect()->route('admin.email-pixels.index')->with('status', 'Registro eliminado (sus aperturas también).');
    }

    /** Interruptores generales del sistema de rastreo. */
    public function settings(Request $request)
    {
        Setting::set(EmailPixel::SETTING_ENABLED, $request->boolean('enabled'));
        Setting::set(EmailPixel::SETTING_RECORDING, $request->boolean('recording'));

        return redirect()->route('admin.email-pixels.index')->with('status', 'Ajustes de rastreo guardados.');
    }

    /** Guarda la lista de IPs internas (tus pruebas) y, opcionalmente, agrega la IP actual. */
    public function internalIps(Request $request)
    {
        $request->validate(['internal_ips' => ['nullable', 'string', 'max:2000']]);
        $raw = (string) $request->input('internal_ips', '');

        $tokens = preg_split('/[\s,;]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY);
        $invalid = array_filter($tokens, fn ($t) => ! filter_var($t, FILTER_VALIDATE_IP));
        if ($invalid) {
            throw ValidationException::withMessages(['internal_ips' => 'IP no válida: ' . implode(', ', $invalid)]);
        }

        if ($request->boolean('add_current') && $request->ip()) {
            $tokens[] = $request->ip();
        }

        Setting::set(EmailPixel::SETTING_INTERNAL_IPS, implode("\n", array_unique($tokens)));

        return redirect()->route('admin.email-pixels.index')->with('status', 'Lista de IPs internas guardada.');
    }

    /** Borra el detalle de aperturas antiguo (IP y navegador) para minimizar datos personales. */
    public function prune(Request $request)
    {
        $days = (int) $request->validate(['days' => ['required', 'integer', 'min:7', 'max:3650']])['days'];
        $deleted = EmailPixelOpen::prune($days);

        return redirect()->route('admin.email-pixels.index')
            ->with('status', "Se eliminaron {$deleted} aperturas de más de {$days} días.");
    }

    /**
     * Acepta "correo@dominio.com", "Nombre <correo@dominio.com>" separados por coma, punto y coma o salto de línea.
     */
    private function parseAddresses(string $raw, string $field): array
    {
        $result = [];

        foreach (preg_split('/[,;\n\r]+/', $raw) as $chunk) {
            $chunk = trim($chunk);
            if ($chunk === '') {
                continue;
            }

            $name = null;
            $email = $chunk;
            if (preg_match('/^(.*?)<\s*([^>]+)\s*>$/', $chunk, $m)) {
                $name = trim($m[1], " \t\"'") ?: null;
                $email = trim($m[2]);
            }

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages([$field => "«{$email}» no es un correo válido."]);
            }

            $result[] = ['email' => mb_strtolower($email), 'name' => $name];
        }

        return $result;
    }
}
