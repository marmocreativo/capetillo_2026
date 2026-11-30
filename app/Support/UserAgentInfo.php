<?php

namespace App\Support;

/**
 * Análisis ligero de User-Agent + IP para aperturas de correo (sin dependencias).
 *
 * kind:
 *  - direct    : el cliente de correo o navegador del destinatario cargó la imagen.
 *  - proxy     : un servicio (Gmail, Apple...) cargó la imagen en nombre del destinatario;
 *                la IP y el dispositivo NO son los del destinatario.
 *  - automated : escáner de seguridad o robot; probablemente no es una lectura humana.
 */
class UserAgentInfo
{
    public static function parse(?string $ua, ?string $ip = null): array
    {
        $ua = trim((string) $ua);
        $result = [
            'device' => 'unknown',
            'os' => null,
            'browser' => null,
            'kind' => 'direct',
            'note' => null,
        ];

        // --- Proxies conocidos
        if (stripos($ua, 'GoogleImageProxy') !== false) {
            return [...$result, 'kind' => 'proxy', 'browser' => 'Gmail',
                'note' => 'Gmail carga las imágenes desde un proxy de Google: la IP y el dispositivo no son del destinatario.'];
        }
        if (stripos($ua, 'YahooMailProxy') !== false) {
            return [...$result, 'kind' => 'proxy', 'browser' => 'Yahoo Mail',
                'note' => 'Yahoo Mail carga las imágenes desde su proxy.'];
        }
        if ($ip && self::isAppleRange($ip)) {
            return [...$result, 'kind' => 'proxy', 'browser' => 'Apple Mail', 'os' => 'Apple',
                'note' => 'Apple Mail Privacy Protection precarga las imágenes: la apertura puede no ser real y la IP no es del destinatario.'];
        }

        // --- Robots y escáneres
        if ($ua === '' || preg_match('/bot|crawl|spider|slurp|scan|monitor|curl|wget|python|java\/|go-http|okhttp|headless|preview|proofpoint|barracuda|mimecast|safelinks|symantec|trendmicro|sophos|forcepoint/i', $ua)) {
            return [...$result, 'kind' => 'automated', 'device' => 'unknown',
                'browser' => $ua === '' ? null : mb_substr($ua, 0, 40),
                'note' => $ua === '' ? 'Sin User-Agent: probablemente un escáner de seguridad.' : 'Parece un robot o escáner de seguridad.'];
        }

        // --- Sistema operativo
        $os = match (true) {
            (bool) preg_match('/Windows NT/i', $ua) => 'Windows',
            (bool) preg_match('/iPhone|iPad|iPod/i', $ua) => 'iOS',
            (bool) preg_match('/Android/i', $ua) => 'Android',
            (bool) preg_match('/Mac OS X|Macintosh/i', $ua) => 'macOS',
            (bool) preg_match('/CrOS/i', $ua) => 'ChromeOS',
            (bool) preg_match('/Linux/i', $ua) => 'Linux',
            default => null,
        };

        // --- Navegador / cliente de correo
        $browser = match (true) {
            (bool) preg_match('/Outlook|Microsoft Office|ms-office/i', $ua) => 'Outlook',
            (bool) preg_match('/Thunderbird/i', $ua) => 'Thunderbird',
            (bool) preg_match('/Edg(e|A|iOS)?\//i', $ua) => 'Edge',
            (bool) preg_match('/OPR\/|Opera/i', $ua) => 'Opera',
            (bool) preg_match('/Firefox|FxiOS/i', $ua) => 'Firefox',
            (bool) preg_match('/Chrome|CriOS/i', $ua) => 'Chrome',
            (bool) preg_match('/Safari/i', $ua) => 'Safari',
            default => null,
        };

        // --- Tipo de dispositivo
        $device = match (true) {
            (bool) preg_match('/iPad|Tablet|Android(?!.*Mobile)/i', $ua) => 'tablet',
            (bool) preg_match('/Mobile|iPhone|iPod|Android/i', $ua) => 'mobile',
            $os !== null => 'desktop',
            default => 'unknown',
        };

        return [...$result, 'device' => $device, 'os' => $os, 'browser' => $browser];
    }

    /** Apple documenta que Mail Privacy Protection sale de 17.0.0.0/8. */
    private static function isAppleRange(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && str_starts_with($ip, '17.');
    }
}
