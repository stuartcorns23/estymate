<?php

namespace App\Http\Controllers;

use App\Enums\EmailStatus;
use App\Models\EmailLog;
use App\Support\Email\SnsMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Amazon SES reports what happened to each email (delivered, bounced, marked as spam, opened) through
 * an Amazon SNS topic that posts here. Each report updates the matching row in the email log.
 */
class SesWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        // SNS posts JSON with a text/plain content type, so read the raw body.
        $message = json_decode($request->getContent(), true);

        if (! is_array($message) || ! SnsMessage::isValid($message)) {
            return response('Invalid signature', 403);
        }

        $topic = config('services.ses_webhook.topic_arn');
        if ($topic && ($message['TopicArn'] ?? null) !== $topic) {
            return response('Unknown topic', 403);
        }

        if ($message['Type'] === 'SubscriptionConfirmation') {
            if (SnsMessage::isAmazonUrl($message['SubscribeURL'] ?? '')) {
                Http::timeout(5)->get($message['SubscribeURL']);
                Log::info('Confirmed the Amazon SNS subscription for SES email events.', ['topic' => $message['TopicArn'] ?? null]);
            }

            return response('Subscribed');
        }

        if ($message['Type'] === 'Notification') {
            $event = json_decode($message['Message'] ?? '', true);

            if (is_array($event)) {
                $this->record($event);
            }
        }

        return response('OK');
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function record(array $event): void
    {
        // Configuration set events use eventType; identity notifications use notificationType.
        $type = $event['eventType'] ?? $event['notificationType'] ?? null;
        $messageId = $event['mail']['messageId'] ?? null;

        if (! is_string($type) || ! is_string($messageId)) {
            return;
        }

        $log = EmailLog::withoutGlobalScopes()->where('provider_message_id', $messageId)->first();

        if (! $log) {
            return;
        }

        switch ($type) {
            case 'Delivery':
                // A bounce or spam report that arrived first stays the status.
                if ($log->status === EmailStatus::Sent) {
                    $log->status = EmailStatus::Delivered;
                    $log->status_detail = null;
                }
                $log->delivered_at ??= $this->time($event['delivery']['timestamp'] ?? null);
                break;

            case 'Bounce':
                $bounce = $event['bounce'] ?? [];
                $reason = $bounce['bouncedRecipients'][0]['diagnosticCode'] ?? null;

                if (($bounce['bounceType'] ?? null) === 'Permanent') {
                    $log->status = EmailStatus::Bounced;
                    $log->bounced_at = $this->time($bounce['timestamp'] ?? null);
                    $log->status_detail = $this->detail('The address does not accept email', $reason);
                } elseif ($log->status === EmailStatus::Sent) {
                    $log->status_detail = $this->detail('Temporary delivery problem, Amazon SES is retrying', $reason);
                }
                break;

            case 'Complaint':
                $log->status = EmailStatus::Complained;
                $log->status_detail = 'The client marked this email as spam.';
                break;

            case 'Reject':
            case 'Rendering Failure':
                $log->status = EmailStatus::Failed;
                $log->status_detail = $this->detail('Amazon SES refused to send it', $event['reject']['reason'] ?? null);
                break;

            case 'DeliveryDelay':
                if ($log->status === EmailStatus::Sent) {
                    $log->status_detail = $this->detail('Delivery is delayed, Amazon SES is retrying', $event['deliveryDelay']['delayType'] ?? null);
                }
                break;

            case 'Open':
                $log->opened_at ??= $this->time($event['open']['timestamp'] ?? null);
                break;
        }

        $log->save();
    }

    private function time(mixed $timestamp): Carbon
    {
        return is_string($timestamp) ? Carbon::parse($timestamp) : now();
    }

    private function detail(string $summary, mixed $reason): string
    {
        return Str::limit(is_string($reason) && $reason !== '' ? "{$summary}: {$reason}" : "{$summary}.", 490);
    }
}
