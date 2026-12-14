<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $conversation_id
 * @property string|null $message_id
 * @property string $original_name
 * @property string $mime_type
 * @property int $size
 * @property string $disk
 * @property string $path
 * @property string $processing_status
 * @property string|null $extracted_text
 * @property string|null $summary
 * @property int $chunk_count
 * @property string|null $processing_error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'conversation_id',
    'message_id',
    'original_name',
    'mime_type',
    'size',
    'disk',
    'path',
    'processing_status',
    'extracted_text',
    'summary',
    'chunk_count',
    'processing_error',
])]
class AiConversationFile extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'chunk_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<AiConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'conversation_id');
    }

    /**
     * @return BelongsTo<AiMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(AiMessage::class, 'message_id');
    }
}
