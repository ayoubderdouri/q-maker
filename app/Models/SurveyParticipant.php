<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $survey_id
 * @property string $name
 * @property string $email
 * @property string $access_code
 * @property string $access_code_hash
 * @property Carbon|null $expires_at
 * @property Carbon|null $used_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'survey_id',
    'name',
    'email',
    'access_code',
    'access_code_hash',
    'expires_at',
    'used_at',
])]
#[Hidden(['access_code', 'access_code_hash'])]
class SurveyParticipant extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_code' => 'encrypted',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Survey, $this>
     */
    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    /**
     * @return HasMany<SurveySubmission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(SurveySubmission::class);
    }
}
