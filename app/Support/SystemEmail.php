<?php

namespace App\Support;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Builds the emails Estymate sends itself (password resets, team invitations) in Estymate's branding,
 * with a plain-text version alongside.
 */
class SystemEmail
{
    /**
     * @param  list<string>  $lines  Paragraphs before the button.
     * @param  list<string>  $after  Smaller print after the button.
     */
    public static function make(
        string $subject,
        string $heading,
        array $lines,
        string $buttonLabel,
        string $url,
        array $after = [],
        ?string $preheader = null,
    ): MailMessage {
        $toHtml = fn (array $paragraphs) => collect($paragraphs)->flatMap(fn (string $text) => EmailBrand::paragraphs($text))->values()->all();

        return (new MailMessage)
            ->subject($subject)
            ->view(['mail.system', 'mail.system-text'], [
                'brand' => EmailBrand::estymate(),
                'subjectLine' => $subject,
                'heading' => $heading,
                'preheader' => $preheader ?? ($lines[0] ?? null),
                'paragraphs' => $toHtml($lines),
                'textParagraphs' => $lines,
                'after' => $toHtml($after),
                'textAfter' => $after,
                'button' => ['label' => $buttonLabel, 'url' => $url],
            ]);
    }
}
