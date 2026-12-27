<?php

namespace App\Models;

use App\Enums\EmailStatus;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One email sent to a client: a document, a payment reminder or a statement. Its status starts as
 * sent (the mail provider accepted it) and moves on as Amazon SES reports delivery, bounces and
 * spam complaints back through the SES webhook.
 */
class EmailLog extends Model
{
    use BelongsToBusiness;

    public const KIND_DOCUMENT = 'document';

    public const KIND_REMINDER = 'reminder';

    public const KIND_STATEMENT = 'statement';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => EmailStatus::class,
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'opened_at' => 'datetime',
            'bounced_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function kindLabel(): string
    {
        return match ($this->kind) {
            self::KIND_REMINDER => 'Payment reminder',
            self::KIND_STATEMENT => 'Statement',
            default => $this->document ? $this->document->type->label() : 'Document',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toListItem(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kindLabel(),
            'to' => $this->to_email,
            'subject' => $this->subject,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_detail' => $this->status_detail,
            'sent_at' => ($this->sent_at ?? $this->created_at)->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'opened_at' => $this->opened_at?->toIso8601String(),
            'document' => $this->document && ! $this->document->trashed() ? [
                'number' => $this->document->number,
                'url' => route("{$this->document->type->plural()}.show", $this->document),
            ] : null,
        ];
    }
}
