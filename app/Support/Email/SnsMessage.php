<?php

namespace App\Support\Email;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Checks that a message posted to the SES webhook really came from Amazon SNS, by verifying its
 * signature against Amazon's signing certificate.
 *
 * @see https://docs.aws.amazon.com/sns/latest/dg/sns-verify-signature-of-message.html
 */
class SnsMessage
{
    private const SIGNED_KEYS = [
        'Notification' => ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'],
        'SubscriptionConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
        'UnsubscribeConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
    ];

    /**
     * @param  array<string, mixed>  $message
     */
    public static function isValid(array $message): bool
    {
        $keys = self::SIGNED_KEYS[$message['Type'] ?? ''] ?? null;
        $certificateUrl = $message['SigningCertURL'] ?? '';

        if (! $keys || ! is_string($message['Signature'] ?? null) || ! self::isAmazonUrl($certificateUrl, '.pem')) {
            return false;
        }

        $algorithm = match ((string) ($message['SignatureVersion'] ?? '')) {
            '1' => OPENSSL_ALGO_SHA1,
            '2' => OPENSSL_ALGO_SHA256,
            default => null,
        };

        if ($algorithm === null) {
            return false;
        }

        $signed = '';
        foreach ($keys as $key) {
            if (isset($message[$key])) {
                $signed .= "{$key}\n{$message[$key]}\n";
            }
        }

        $certificate = self::certificate($certificateUrl);
        $signature = base64_decode($message['Signature'], true);

        return $certificate && $signature !== false
            && openssl_verify($signed, $signature, $certificate, $algorithm) === 1;
    }

    /**
     * SNS only sends certificate and subscribe links on its own https hosts, such as
     * sns.eu-west-2.amazonaws.com.
     */
    public static function isAmazonUrl(string $url, string $pathSuffix = ''): bool
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? '') === 'https'
            && ! isset($parts['port'], $parts['user'])
            && preg_match('/^sns\.[a-z0-9-]+\.amazonaws\.com(\.cn)?$/', $parts['host'] ?? '') === 1
            && str_ends_with($parts['path'] ?? '', $pathSuffix);
    }

    private static function certificate(string $url): ?string
    {
        $pem = Cache::remember('sns-cert:'.sha1($url), now()->addDay(), function () use ($url) {
            $response = Http::timeout(5)->get($url);

            return $response->successful() ? $response->body() : '';
        });

        return str_contains($pem, 'BEGIN CERTIFICATE') ? $pem : null;
    }
}
