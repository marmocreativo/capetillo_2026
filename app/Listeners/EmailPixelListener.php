<?php

namespace App\Listeners;

use App\Models\ContactMessage;
use App\Models\EmailPixel;
use App\Models\EventContact;
use App\Models\Setting;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Agrega un pixel de rastreo a TODO correo HTML que envía la aplicación y registra
 * remitente, destinatarios, copias y asunto. Se engancha al evento de envío de Laravel,
 * así que los correos nuevos lo heredan sin tocar cada clase Mailable.
 *
 * Regla de oro: un fallo aquí NUNCA debe impedir que el correo se envíe.
 */
class EmailPixelListener
{
    /** Pixel del correo que está a punto de enviarse (el envío es secuencial en cada proceso PHP). */
    private static ?EmailPixel $pending = null;

    public function sending(MessageSending $event): void
    {
        self::$pending = null;

        try {
            if (! Setting::bool(EmailPixel::SETTING_ENABLED, true)) {
                return;
            }

            $message = $event->message;
            if (! $message instanceof Email) {
                return;
            }

            $html = $message->getHtmlBody();
            if (! is_string($html) || trim($html) === '') {
                return; // solo correos con HTML; el texto plano no puede cargar imágenes
            }

            $from = $this->addresses($message->getFrom());
            $to = $this->addresses($message->getTo());
            $cc = $this->addresses($message->getCc());
            $bcc = $this->addresses($message->getBcc());
            $replyTo = $this->addresses($message->getReplyTo());
            $subject = $message->getSubject();

            $related = $this->relatedModel($event->data ?? []);

            $pixel = EmailPixel::create([
                'source' => 'system',
                'mailable' => $event->data['__laravel_mailable'] ?? null,
                'subject' => $subject,
                'from_email' => $from[0]['email'] ?? null,
                'from_name' => $from[0]['name'] ?? null,
                'to' => $to,
                'cc' => $cc,
                'bcc' => $bcc,
                'reply_to' => $replyTo,
                'search_text' => EmailPixel::buildSearchText($from[0]['email'] ?? null, $subject, $to, $cc, $bcc),
                'related_type' => $related?->getMorphClass(),
                'related_id' => $related?->getKey(),
            ]);

            $img = $pixel->snippet();
            $count = 0;
            $html = preg_replace('~</body>~i', $img . '</body>', $html, 1, $count);
            if (! $count) {
                $html .= $img;
            }

            $message->html($html, $message->getHtmlCharset() ?? 'utf-8');

            self::$pending = $pixel;
        } catch (\Throwable $e) {
            self::$pending = null;
            report($e);
        }
    }

    public function sent(MessageSent $event): void
    {
        try {
            if (self::$pending) {
                self::$pending->forceFill(['sent_at' => now()])->saveQuietly();
            }
        } catch (\Throwable $e) {
            report($e);
        } finally {
            self::$pending = null;
        }
    }

    /** @param  Address[]  $addresses */
    private function addresses(array $addresses): array
    {
        return array_values(array_map(fn (Address $a) => [
            'email' => $a->getAddress(),
            'name' => $a->getName() ?: null,
        ], $addresses));
    }

    /** Si el Mailable expone un ContactMessage / EventContact, el pixel queda ligado a él. */
    private function relatedModel(array $data): ?object
    {
        foreach (['contactMessage', 'eventContact'] as $key) {
            $candidate = $data[$key] ?? null;
            if ($candidate instanceof ContactMessage || $candidate instanceof EventContact) {
                return $candidate;
            }
        }

        return null;
    }
}
