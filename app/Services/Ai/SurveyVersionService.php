<?php

namespace App\Services\Ai;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\SurveyVersion;
use Illuminate\Support\Facades\DB;

class SurveyVersionService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function snapshot(
        AiConversation $conversation,
        array $data,
        string $description,
        ?AiMessage $message = null,
    ): SurveyVersion {
        return DB::transaction(function () use ($conversation, $data, $description, $message): SurveyVersion {
            $lastNumber = $conversation->versions()->lockForUpdate()->max('version_number') ?? 0;

            return $conversation->versions()->create([
                'survey_id' => $conversation->survey_id,
                'message_id' => $message?->id,
                'created_by' => $conversation->user_id,
                'version_number' => ((int) $lastNumber) + 1,
                'description' => $description,
                'data' => $data,
            ]);
        });
    }

    public function restore(AiConversation $conversation, SurveyVersion $version): SurveyVersion
    {
        $message = $conversation->messages()->create([
            'role' => 'assistant',
            'content' => "Version V{$version->version_number} restaurée comme nouveau brouillon.",
            'operation' => [
                'description' => "Restauration de la version V{$version->version_number}",
                'operations' => [['type' => 'restore_version', 'version_id' => $version->id]],
            ],
            'status' => 'completed',
        ]);
        $conversation->update([
            'draft_data' => $version->data,
            'draft_revision' => $conversation->draft_revision + 1,
        ]);

        return $this->snapshot(
            $conversation,
            $version->data,
            "Restauration de la version V{$version->version_number}",
            $message,
        );
    }
}
