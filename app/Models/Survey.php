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
 * @property array<string, mixed> $data
 * @property string $user_id
 * @property string $access_mode
 * @property bool $is_published
 * @property bool $single_use
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'data',
    'user_id',
    'access_mode',
    'is_published',
    'single_use',
])]
class Survey extends Model
{
    public const ACCESS_PUBLIC = 'public';

    public const ACCESS_PROTECTED = 'protected';

    /**
     * @var list<string>
     */
    public const ACCESS_MODES = [
        self::ACCESS_PUBLIC,
        self::ACCESS_PROTECTED,
    ];

    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'is_published' => 'boolean',
            'single_use' => 'boolean',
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
     * @return HasMany<SurveyParticipant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(SurveyParticipant::class);
    }

    /**
     * @return HasMany<SurveySubmission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(SurveySubmission::class);
    }

    /**
     * @return HasMany<AiConversation, $this>
     */
    public function aiConversations(): HasMany
    {
        return $this->hasMany(AiConversation::class);
    }

    /**
     * @return HasMany<SurveyVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(SurveyVersion::class);
    }
}
