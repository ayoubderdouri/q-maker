<?php

namespace App\Jobs;

use App\Models\AiConversationFile;
use App\Services\Ai\DocumentProcessingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessAiConversationFile implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public readonly string $fileId) {}

    public function handle(DocumentProcessingService $processor): void
    {
        $file = AiConversationFile::query()->find($this->fileId);
        if ($file) {
            $processor->process($file);
        }
    }
}
