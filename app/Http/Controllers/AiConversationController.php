<?php

namespace App\Http\Controllers;

use App\Exceptions\SurveyDraftConflictException;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Survey;
use App\Services\Ai\AiOrchestrator;
use App\Services\Ai\SurveyOperationService;
use App\Services\Ai\SurveyVersionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class AiConversationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', AiConversation::class);
        $validated = $request->validate([
            'survey_id' => ['nullable', 'uuid', 'exists:surveys,id'],
        ]);

        $conversations = AiConversation::query()
            ->where('user_id', $request->user()->id)
            ->when(isset($validated['survey_id']), fn ($query) => $query->where('survey_id', $validated['survey_id']))
            ->latest('updated_at')
            ->get(['id', 'survey_id', 'title', 'draft_revision', 'created_at', 'updated_at'])
            ->map(fn (AiConversation $conversation): array => [
                'id' => $conversation->id,
                'survey_id' => $conversation->survey_id,
                'title' => $conversation->title,
                'draft_revision' => $conversation->draft_revision,
                'created_at' => $conversation->created_at?->toISOString(),
                'updated_at' => $conversation->updated_at?->toISOString(),
            ]);

        return response()->json(['conversations' => $conversations]);
    }

    public function store(Request $request, SurveyOperationService $operations): JsonResponse
    {
        Gate::authorize('create', AiConversation::class);
        $validated = $request->validate([
            'survey_id' => ['nullable', 'uuid', 'exists:surveys,id'],
            'title' => ['nullable', 'string', 'max:120'],
            'draft_data' => ['required', 'array'],
        ]);
        $operations->validate($validated['draft_data']);

        $surveyId = is_string($validated['survey_id'] ?? null)
            ? $validated['survey_id']
            : null;
        $survey = $surveyId ? Survey::query()->findOrFail($surveyId) : null;
        if ($survey) {
            Gate::authorize('update', $survey);
        }

        $conversation = $request->user()->aiConversations()->create([
            'survey_id' => $survey?->id,
            'title' => trim((string) ($validated['title'] ?? '')) ?: 'Nouvelle conversation',
            'draft_data' => $validated['draft_data'],
            'draft_revision' => 0,
        ]);

        return response()->json($this->serialize($conversation->load(['messages', 'files', 'versions'])), 201);
    }

    public function show(AiConversation $conversation): JsonResponse
    {
        Gate::authorize('view', $conversation);

        return response()->json($this->serialize($conversation->load(['messages.files', 'files', 'versions'])));
    }

    public function update(Request $request, AiConversation $conversation): JsonResponse
    {
        Gate::authorize('update', $conversation);
        $validated = $request->validate(['title' => ['required', 'string', 'max:120']]);
        $conversation->update(['title' => trim($validated['title'])]);

        return response()->json(['conversation' => $conversation->only(['id', 'title'])]);
    }

    public function destroy(AiConversation $conversation): JsonResponse
    {
        Gate::authorize('delete', $conversation);
        foreach ($conversation->files as $file) {
            Storage::disk($file->disk)->delete($file->path);
        }
        $conversation->delete();

        return response()->json([], 204);
    }

    public function syncDraft(
        Request $request,
        AiConversation $conversation,
        SurveyOperationService $operations,
    ): JsonResponse {
        Gate::authorize('update', $conversation);
        $validated = $request->validate([
            'draft_data' => ['required', 'array'],
            'expected_revision' => ['required', 'integer', 'min:0'],
        ]);
        $operations->validate($validated['draft_data']);

        try {
            $conversation = DB::transaction(function () use ($conversation, $validated): AiConversation {
                $conversation = AiConversation::query()->lockForUpdate()->findOrFail($conversation->id);
                if ($conversation->draft_revision !== (int) $validated['expected_revision']) {
                    throw new SurveyDraftConflictException;
                }

                if ($conversation->draft_data !== $validated['draft_data']) {
                    $conversation->update([
                        'draft_data' => $validated['draft_data'],
                        'draft_revision' => $conversation->draft_revision + 1,
                    ]);
                }

                return $conversation;
            });
        } catch (SurveyDraftConflictException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'draft_revision' => $conversation->refresh()->draft_revision,
                'draft_data' => $conversation->draft_data,
            ], 409);
        }

        return response()->json([
            'draft_revision' => $conversation->draft_revision,
            'draft_data' => $conversation->draft_data,
        ]);
    }

    public function message(
        Request $request,
        AiConversation $conversation,
        AiOrchestrator $orchestrator,
    ): JsonResponse {
        Gate::authorize('update', $conversation);
        $validated = $request->validate([
            'content' => ['required', 'string', 'max:12000'],
            'draft_data' => ['required', 'array'],
            'expected_revision' => ['required', 'integer', 'min:0'],
            'file_ids' => ['array', 'max:5'],
            'file_ids.*' => ['uuid'],
        ]);

        $fileIds = array_values(array_unique($validated['file_ids'] ?? []));
        $ownedFileCount = $conversation->files()
            ->whereIn('id', $fileIds)
            ->where('processing_status', 'completed')
            ->count();
        if ($ownedFileCount !== count($fileIds)) {
            return response()->json(['message' => 'Une pièce jointe n’appartient pas à cette conversation ou n’est pas encore prête.'], 422);
        }

        try {
            $result = $orchestrator->send(
                $conversation,
                trim($validated['content']),
                $validated['draft_data'],
                (int) $validated['expected_revision'],
                $fileIds,
            );
        } catch (SurveyDraftConflictException $exception) {
            $conversation->refresh();

            return response()->json([
                'message' => $exception->getMessage(),
                'draft_revision' => $conversation->draft_revision,
                'draft_data' => $conversation->draft_data,
            ], 409);
        } catch (ValidationException $exception) {
            Log::warning('AI survey operation validation failed.', [
                'conversation_id' => $conversation->id,
                'errors' => $exception->errors(),
            ]);

            return response()->json([
                'message' => collect($exception->errors())->flatten()->first()
                    ?? 'Le résultat de l’assistant n’a pas passé la validation du survey.',
            ], 422);
        } catch (\Throwable $exception) {
            Log::warning('AI survey operation failed.', [
                'conversation_id' => $conversation->id,
                'exception' => $exception::class,
                'error_message' => $exception->getMessage(),
                'error_code' => $exception->getCode(),
            ]);

            return response()->json([
                'message' => str_contains(strtolower($exception->getMessage()), 'model')
                    ? 'Le modèle OpenAI configuré n’est pas disponible. Vérifiez OPENAI_MODEL, puis réessayez.'
                    : 'L’assistant n’a pas pu traiter cette demande. Le brouillon précédent n’a pas été modifié.',
            ], 502);
        }

        return response()->json($this->serialize($result['conversation']->load(['messages.files', 'files', 'versions'])));
    }

    public function restoreVersion(
        Request $request,
        AiConversation $conversation,
        string $version,
        SurveyVersionService $versions,
    ): JsonResponse {
        Gate::authorize('update', $conversation);
        $validated = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:0'],
        ]);

        $versionModel = $conversation->versions()->findOrFail($version);

        try {
            DB::transaction(function () use ($conversation, $versionModel, $validated, $versions): void {
                $conversation = AiConversation::query()->lockForUpdate()->findOrFail($conversation->id);
                if ($conversation->draft_revision !== (int) $validated['expected_revision']) {
                    throw new SurveyDraftConflictException;
                }
                $versions->restore($conversation, $versionModel);
            });
        } catch (SurveyDraftConflictException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'draft_revision' => $conversation->refresh()->draft_revision,
                'draft_data' => $conversation->draft_data,
            ], 409);
        }

        return response()->json($this->serialize($conversation->refresh()->load(['messages.files', 'files', 'versions'])));
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(AiConversation $conversation): array
    {
        return [
            'conversation' => [
                'id' => $conversation->id,
                'survey_id' => $conversation->survey_id,
                'title' => $conversation->title,
                'draft_data' => $conversation->draft_data,
                'draft_revision' => $conversation->draft_revision,
                'created_at' => $conversation->created_at?->toISOString(),
                'updated_at' => $conversation->updated_at?->toISOString(),
                'messages' => $conversation->messages->map(fn (AiMessage $message): array => [
                    'id' => $message->id,
                    'role' => $message->role,
                    'content' => $message->content,
                    'status' => $message->status,
                    'operation' => $message->operation,
                    'created_at' => $message->created_at?->toISOString(),
                    'files' => $message->files->map(fn ($file): array => [
                        'id' => $file->id,
                        'original_name' => $file->original_name,
                    ])->values(),
                ])->values(),
                'files' => $conversation->files->map(fn ($file): array => [
                    'id' => $file->id,
                    'original_name' => $file->original_name,
                    'mime_type' => $file->mime_type,
                    'size' => $file->size,
                    'processing_status' => $file->processing_status,
                    'processing_error' => $file->processing_status === 'failed' ? 'Le fichier n’a pas pu être traité.' : null,
                    'created_at' => $file->created_at?->toISOString(),
                ])->values(),
                'versions' => $conversation->versions->map(fn ($version): array => [
                    'id' => $version->id,
                    'version_number' => $version->version_number,
                    'description' => $version->description,
                    'data' => $version->data,
                    'created_at' => $version->created_at?->toISOString(),
                ])->values(),
            ],
        ];
    }
}
