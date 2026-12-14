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
 * @property string $user_id
 * @property string|null $survey_id
 * @property string $title
 * @property array<string, mixed>|null $draft_data
 * @property int $draft_revision
 * @property string|null $summary
 * @property string|null $summarized_through_message
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'survey_id',
    'title',
    'draft_data',
    'draft_revision',
    'summary',
    'summarized_through_message',
])]
class AiConversation extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'draft_data' => 'array',
            'draft_revision' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Survey, $this>
     */
    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    /**
     * @return HasMany<AiMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class, 'conversation_id')->oldest();
    }

    /**
     * @return HasMany<AiConversationFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(AiConversationFile::class, 'conversation_id')->latest();
    }

    /**
     * @return HasMany<SurveyVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(SurveyVersion::class, 'conversation_id')->latest('version_number');
    }

    /**
     * @return HasMany<AiTokenUsage, $this>
     */
    public function tokenUsages(): HasMany
    {
        return $this->hasMany(AiTokenUsage::class, 'conversation_id');
    }
}
