<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A client opening a document's online page ("page") or its PDF ("pdf") from the link in their email.
 * The visitor is a hash of the IP address and browser, so repeat visits can be told apart without
 * keeping the address itself.
 */
class DocumentView extends Model
{
    use BelongsToBusiness;

    public const KIND_PAGE = 'page';

    public const KIND_PDF = 'pdf';

    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'viewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
