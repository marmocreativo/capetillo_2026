<?php

namespace App\Http\Controllers;

use App\Models\EmailPixel;
use App\Models\EmailPixelOpen;
use App\Models\Setting;
use App\Support\UserAgentInfo;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Endpoint público del pixel: /px/{token}.gif
 *
 * - Siempre responde el mismo GIF de 1x1, exista o no el token (no revela qué tokens son válidos).
 * - Nunca debe fallar: un error de BD no puede romper la carga de la imagen.
 */
class EmailPixelController extends Controller
{
    /** GIF transparente de 1x1 (43 bytes). */
    private const GIF = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public function show(Request $request, string $token): Response
    {
        try {
            $this->record($request, $token);
        } catch (\Throwable $e) {
            report($e);
        }

        $gif = base64_decode(self::GIF);

        return response($gif, 200, [
            'Content-Type' => 'image/gif',
            'Content-Length' => (string) strlen($gif),
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function record(Request $request, string $token): void
    {
        if (! Setting::bool(EmailPixel::SETTING_RECORDING, true)) {
            return;
        }

        $pixel = EmailPixel::where('token', $token)->first();
        if (! $pixel) {
            return;
        }

        $ua = $request->userAgent();
        $ip = $request->ip();
        $info = UserAgentInfo::parse($ua, $ip);
        $now = now();

        // El contador siempre avanza; el detalle se limita para que nadie pueda inflar la base de datos.
        if ($pixel->opens()->count() < EmailPixel::OPENS_STORED_LIMIT) {
            EmailPixelOpen::create([
                'email_pixel_id' => $pixel->id,
                'opened_at' => $now,
                'ip' => $ip,
                'user_agent' => $ua ? mb_substr($ua, 0, 500) : null,
                'device' => $info['device'],
                'os' => $info['os'],
                'browser' => $info['browser'],
                'kind' => $info['kind'],
                'note' => $info['note'],
            ]);
        }

        $pixel->increment('opens_count');
        $pixel->forceFill([
            'first_opened_at' => $pixel->first_opened_at ?? $now,
            'last_opened_at' => $now,
        ])->saveQuietly();
    }
}
