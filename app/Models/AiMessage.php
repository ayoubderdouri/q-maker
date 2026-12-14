<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $conversation_id
 * @property string $role
 * @property string $content
 * @property array<string, mixed>|null $operation
 * @property string $status
 * @property string|null $error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'conversation_id',
    'role',
    'content',
    'operation',
    'status',
    'error',
])]
class AiMessage extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['operation' => 'array'];
    }

    /**
     * @return BelongsTo<AiConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'conversation_id');
    }

    /**
     * @return HasMany<AiConversationFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(AiConversationFile::class, 'message_id');
    }

    /**
     * @return HasMany<AiTokenUsage, $this>
     */
    public function tokenUsages(): HasMany
    {
        return $this->hasMany(AiTokenUsage::class, 'message_id');
    }
}
