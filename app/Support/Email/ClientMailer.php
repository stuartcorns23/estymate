<?php

namespace App\Support\Email;

use App\Enums\EmailStatus;
use App\Models\Client;
use App\Models\Document;
use App\Models\EmailLog;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Message;
use Throwable;

/**
 * Sends an email to a client and records it in the email log, so the business can see what was sent,
 * when, and whether it reached the client.
 */
class ClientMailer
{
    /**
     * Send the email, logging it either way. A failure is logged and then thrown again for the caller
     * to report.
     *
     * @throws Throwable
     */
    public static function send(string $to, Mailable $mail, string $kind, ?Document $document = null, ?Client $client = null): EmailLog
    {
        $client ??= $document?->client;

        $log = new EmailLog([
            'client_id' => $client?->id,
            'document_id' => $document?->id,
            'kind' => $kind,
            'to_email' => $to,
            'subject' => Str::limit((string) $mail->envelope()->subject, 250),
            'status' => EmailStatus::Sent,
        ]);
        $log->business_id = $document->business_id ?? $client?->business_id;

        try {
            $sent = Mail::to($to)->send($mail);
        } catch (Throwable $e) {
            $log->forceFill([
                'status' => EmailStatus::Failed,
                'status_detail' => Str::limit($e->getMessage(), 490),
            ])->save();

            throw $e;
        }

        $log->forceFill([
            'sent_at' => now(),
            'provider_message_id' => $sent instanceof SentMessage ? self::messageId($sent) : null,
        ])->save();

        return $log;
    }

    /**
     * Amazon SES gives each email its own id, which its delivery and bounce reports refer to.
     */
    private static function messageId(SentMessage $sent): ?string
    {
        $message = $sent->getOriginalMessage();

        if ($message instanceof Message && $message->getHeaders()->has('X-SES-Message-ID')) {
            return $message->getHeaders()->get('X-SES-Message-ID')->getBodyAsString();
        }

        return $sent->getMessageId() ?: null;
    }
}
