<?php

namespace App\Support\Email;

use App\Models\Document;
use App\Models\DocumentView;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Records a client opening a document from the link in their email.
 */
class DocumentViews
{
    /**
     * Visits from the same browser this close together count once.
     */
    public const REPEAT_MINUTES = 30;

    /**
     * Link checkers and previewers that fetch pages without a person looking at them.
     */
    private const AUTOMATED = '/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|curl|wget|python|java\/|go-http|headless|scanner|proofpoint|mimecast|barracuda|safelinks/i';

    public static function record(Request $request, Document $document, string $kind): void
    {
        $agent = (string) $request->userAgent();

        if ($agent === '' || preg_match(self::AUTOMATED, $agent) || self::isTeamMember($request->user(), $document)) {
            return;
        }

        $visitor = hash_hmac('sha256', $request->ip().'|'.$agent, (string) config('app.key'));

        $seenRecently = DocumentView::withoutGlobalScopes()
            ->where('document_id', $document->id)
            ->where('kind', $kind)
            ->where('visitor', $visitor)
            ->where('viewed_at', '>=', now()->subMinutes(self::REPEAT_MINUTES))
            ->exists();

        if ($seenRecently) {
            return;
        }

        $view = new DocumentView([
            'document_id' => $document->id,
            'kind' => $kind,
            'visitor' => $visitor,
            'device' => self::device($agent),
            'viewed_at' => now(),
        ]);
        $view->business_id = $document->business_id;
        $view->save();

        // Without touching updated_at, which means "last edited" for a document.
        DB::table('documents')->where('id', $document->id)->update([
            'first_viewed_at' => $document->first_viewed_at ?? now(),
            'last_viewed_at' => now(),
            'view_count' => DB::raw('view_count + 1'),
        ]);
    }

    /**
     * The business's own people previewing the client's page don't count as the client viewing it.
     */
    private static function isTeamMember(?User $user, Document $document): bool
    {
        return $user !== null && $user->businesses()->whereKey($document->business_id)->exists();
    }

    /**
     * A short, readable description such as "Safari on iPhone".
     */
    public static function device(string $agent): ?string
    {
        $platform = match (true) {
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Macintosh') => 'Mac',
            str_contains($agent, 'CrOS') => 'Chromebook',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Firefox/') || str_contains($agent, 'FxiOS') => 'Firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => null,
        };

        return match (true) {
            $browser && $platform => "{$browser} on {$platform}",
            default => $browser ?? $platform,
        };
    }
}
