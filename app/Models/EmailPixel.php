<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

class EmailPixel extends Model
{
    public const SETTING_ENABLED = 'email_pixel.enabled';     // agregar pixel a los correos nuevos
    public const SETTING_RECORDING = 'email_pixel.recording'; // registrar las aperturas que lleguen
    public const SETTING_INTERNAL_IPS = 'email_pixel.internal_ips'; // IPs propias (pruebas) que se marcan como internas
    public const OPENS_STORED_LIMIT = 200;                    // máximo de filas de detalle por pixel

    protected $fillable = [
        'token', 'source', 'mailable', 'subject', 'from_email', 'from_name',
        'to', 'cc', 'bcc', 'reply_to', 'search_text', 'related_type', 'related_id',
        'notes', 'created_by', 'sent_at',
    ];

    protected $casts = [
        'to' => 'array',
        'cc' => 'array',
        'bcc' => 'array',
        'reply_to' => 'array',
        'sent_at' => 'datetime',
        'first_opened_at' => 'datetime',
        'last_opened_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (EmailPixel $pixel) {
            $pixel->token ??= Str::random(40);
        });
    }

    public function opens(): HasMany
    {
        return $this->hasMany(EmailPixelOpen::class)->orderByDesc('opened_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function related(): MorphTo
    {
        return $this->morphTo();
    }

    /** IPs internas guardadas (una por línea en el ajuste). */
    public static function savedInternalIps(): array
    {
        return self::parseIps((string) Setting::get(self::SETTING_INTERNAL_IPS, ''));
    }

    /** IPs internas guardadas + la IP desde la que se está viendo el panel. */
    public static function internalIps(?string $currentIp = null): array
    {
        return array_values(array_unique(array_filter([...self::savedInternalIps(), $currentIp])));
    }

    /** Extrae las IPs válidas de un texto separado por espacios, comas, punto y coma o saltos de línea. */
    public static function parseIps(string $raw): array
    {
        $tokens = preg_split('/[\s,;]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_filter($tokens, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP))));
    }

    public function isManual(): bool
    {
        return $this->source === 'manual';
    }

    public function url(): string
    {
        return route('email-pixel.show', $this->token);
    }

    /** Etiqueta HTML lista para pegar en un correo. */
    public function snippet(): string
    {
        return '<img src="' . e($this->url()) . '" width="1" height="1" alt="" '
            . 'style="display:block;width:1px;height:1px;border:0;opacity:0;" />';
    }

    /** Lista plana de correos para mostrar: "Nombre <correo>, ...". */
    public static function formatAddresses(?array $addresses): string
    {
        return collect($addresses ?? [])
            ->map(fn ($a) => ($a['name'] ?? '') !== '' ? "{$a['name']} <{$a['email']}>" : ($a['email'] ?? ''))
            ->filter()
            ->implode(', ');
    }

    /** Texto plano para el buscador del admin. */
    public static function buildSearchText(?string $fromEmail, ?string $subject, array ...$lists): string
    {
        $parts = [$fromEmail, $subject];
        foreach ($lists as $list) {
            foreach ($list as $a) {
                $parts[] = $a['email'] ?? null;
                $parts[] = $a['name'] ?? null;
            }
        }

        return mb_strtolower(implode(' ', array_filter($parts)));
    }
}
