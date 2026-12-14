<?php

namespace App\Services\Ai;

use App\Models\AiConversationFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\Element\Text;
use PhpOffice\PhpWord\Element\TextBreak;
use PhpOffice\PhpWord\IOFactory;
use RuntimeException;
use Smalot\PdfParser\Parser;
use Throwable;

class DocumentProcessingService
{
    public function __construct(private readonly OpenAiService $openAi) {}

    public function process(AiConversationFile $file): void
    {
        $file->update([
            'processing_status' => 'processing',
            'processing_error' => null,
        ]);

        try {
            $path = Storage::disk($file->disk)->path($file->path);
            $text = trim(match ($file->mime_type) {
                'application/pdf' => (new Parser)->parseFile($path)->getText(),
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => $this->extractDocx($path),
                default => throw new RuntimeException('Unsupported document type.'),
            });

            if ($text === '') {
                throw new RuntimeException('No readable text was found in the document.');
            }

            $chunks = str_split($text, max(2000, (int) config('ai.document_chunk_characters')));
            $summary = $this->summarize($file, $chunks);

            $file->update([
                'extracted_text' => $text,
                'summary' => $summary,
                'chunk_count' => count($chunks),
                'processing_status' => 'completed',
                'processing_error' => null,
            ]);
        } catch (Throwable $exception) {
            $file->update([
                'processing_status' => 'failed',
                'processing_error' => 'The document could not be processed.',
            ]);

            throw $exception;
        }
    }

    private function extractDocx(string $path): string
    {
        $phpWord = IOFactory::load($path, 'Word2007');
        $parts = [];
        foreach ($phpWord->getSections() as $section) {
            $this->readElements($section->getElements(), $parts);
        }

        return implode("\n", $parts);
    }

    /**
     * @param  array<int, object>  $elements
     * @param  list<string>  $parts
     */
    private function readElements(array $elements, array &$parts): void
    {
        foreach ($elements as $element) {
            if ($element instanceof Text) {
                $text = $element->getText();
                if (is_string($text)) {
                    $parts[] = $text;
                }
            } elseif ($element instanceof TextBreak) {
                $parts[] = '';
            } elseif ($element instanceof Table) {
                foreach ($element->getRows() as $row) {
                    foreach ($row->getCells() as $cell) {
                        $this->readElements($cell->getElements(), $parts);
                    }
                }
            } elseif ($element instanceof AbstractContainer) {
                $this->readElements($element->getElements(), $parts);
            }
        }
    }

    /**
     * @param  list<string>  $chunks
     */
    private function summarize(AiConversationFile $file, array $chunks): string
    {
        if (count($chunks) === 1) {
            return $chunks[0];
        }

        $summaries = [];
        foreach ($chunks as $index => $chunk) {
            $result = $this->openAi->structured(
                $file->conversation,
                'document_summary',
                'Résume fidèlement cet extrait de document pour une future création de questionnaire. Conserve les faits, concepts, définitions, chiffres et relations importants. Ne commente pas le document.',
                [[
                    'role' => 'user',
                    'content' => 'Extrait '.($index + 1).'/'.count($chunks).":\n".$chunk,
                ]],
                [
                    'type' => 'object',
                    'required' => ['summary'],
                    'properties' => ['summary' => ['type' => 'string']],
                    'additionalProperties' => false,
                ],
            );

            $summaries[] = (string) ($result['summary'] ?? '');
        }

        return implode("\n\n", array_filter($summaries));
    }
}
