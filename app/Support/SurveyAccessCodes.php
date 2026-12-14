<?php

namespace App\Support;

use App\Models\Survey;
use Illuminate\Support\Str;

final class SurveyAccessCodes
{
    public static function generate(): string
    {
        return Str::upper(Str::random(12));
    }

    public static function hash(Survey $survey, string $code): string
    {
        return hash_hmac(
            'sha256',
            $survey->id.'|'.Str::upper(trim($code)),
            (string) config('app.key'),
        );
    }
}
