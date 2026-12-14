<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessAiConversationFile;
use App\Models\AiConversation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\File;

class AiConversationFileController extends Controller
{
    public function store(Request $request, AiConversation $conversation): JsonResponse
    {
        Gate::authorize('update', $conversation);
        $validated = $request->validate([
            'file' => [
                'required',
                File::types([
                    'application/pdf',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                ])
                    ->extensions(['pdf', 'docx'])
                    ->max((int) (config('ai.max_attachment_bytes') / 1024)),
            ],
        ]);

        $upload = $validated['file'];
        if (! $upload instanceof UploadedFile) {
            abort(422);
        }
        $path = $upload->store("ai-conversations/{$conversation->id}", 'local');

        $file = $conversation->files()->create([
            'original_name' => $upload->getClientOriginalName(),
            'mime_type' => $upload->getMimeType(),
            'size' => $upload->getSize(),
            'disk' => 'local',
            'path' => $path,
            'processing_status' => 'pending',
        ]);

        ProcessAiConversationFile::dispatch($file->id);

        return response()->json([
            'file' => [
                'id' => $file->id,
                'original_name' => $file->original_name,
                'processing_status' => $file->processing_status,
            ],
        ], 202);
    }

    public function show(AiConversation $conversation, string $file): JsonResponse
    {
        Gate::authorize('view', $conversation);
        $fileModel = $conversation->files()->findOrFail($file);

        return response()->json([
            'file' => [
                'id' => $fileModel->id,
                'original_name' => $fileModel->original_name,
                'processing_status' => $fileModel->processing_status,
                'processing_error' => $fileModel->processing_status === 'failed'
                    ? 'Le fichier n’a pas pu être traité.'
                    : null,
                'chunk_count' => $fileModel->chunk_count,
            ],
        ]);
    }
}
