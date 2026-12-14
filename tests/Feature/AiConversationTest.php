<?php

namespace Tests\Feature;

use App\Jobs\ProcessAiConversationFile;
use App\Models\AiConversation;
use App\Models\AiTokenUsage;
use App\Models\Survey;
use App\Models\SurveyVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AiConversationTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_conversation_and_draft_are_owner_scoped(): void
    {
        $owner = $this->creator();
        $other = $this->creator();

        $response = $this->actingAs($owner)->postJson(route('ai.conversations.store'), [
            'draft_data' => $this->draft(),
        ]);

        $response->assertCreated();
        $conversation = AiConversation::query()->sole();
        $this->assertTrue($conversation->user()->is($owner));

        $this->actingAs($other)
            ->getJson(route('ai.conversations.show', $conversation))
            ->assertForbidden();
    }

    public function test_ai_message_applies_operation_and_creates_version_and_usage(): void
    {
        config()->set('ai.openai.api_key', 'test-key');
        config()->set('ai.openai.model', 'test-model');
        $user = $this->creator();
        $conversation = $user->aiConversations()->create([
            'title' => 'Big Data',
            'draft_data' => $this->draft(),
        ]);

        Http::fake([
            '*/responses' => Http::response([
                'output' => [[
                    'content' => [[
                        'type' => 'output_text',
                        'text' => json_encode([
                            'assistant_message' => 'Question 1 réécrite.',
                            'description' => 'Réécriture de la question 1.',
                            'operations' => [[
                                'type' => 'update_question',
                                'question' => 'q1',
                                'patch' => ['title' => 'Expliquez les 3V du Big Data.'],
                            ]],
                        ], JSON_THROW_ON_ERROR),
                    ]],
                ]],
                'usage' => [
                    'input_tokens' => 200,
                    'output_tokens' => 40,
                    'input_tokens_details' => ['cached_tokens' => 50],
                ],
            ]),
        ]);

        $response = $this->actingAs($user)
            ->postJson(route('ai.conversations.messages.store', $conversation), [
                'content' => 'Réécris la question 1.',
                'draft_data' => $this->draft(),
                'expected_revision' => 0,
                'file_ids' => [],
            ]);

        $response->assertOk()
            ->assertJsonPath('conversation.draft_revision', 1)
            ->assertJsonPath('conversation.draft_data.pages.0.elements.0.title', 'Expliquez les 3V du Big Data.')
            ->assertJsonCount(2, 'conversation.messages');

        $this->assertDatabaseCount('survey_versions', 1);
        $version = SurveyVersion::query()->sole();
        $this->assertSame(1, $version->version_number);
        $this->assertNotNull($version->message_id);

        $usage = AiTokenUsage::query()->sole();
        $this->assertSame(200, $usage->input_tokens);
        $this->assertSame(40, $usage->output_tokens);
        $this->assertSame(50, $usage->cached_input_tokens);
    }

    public function test_stale_draft_revision_returns_conflict_without_ai_request(): void
    {
        $user = $this->creator();
        $conversation = $user->aiConversations()->create([
            'draft_data' => $this->draft(),
            'draft_revision' => 2,
        ]);

        Http::fake();

        $this->actingAs($user)
            ->postJson(route('ai.conversations.messages.store', $conversation), [
                'content' => 'Ajoute une question.',
                'draft_data' => $this->draft(),
                'expected_revision' => 1,
            ])
            ->assertConflict()
            ->assertJsonPath('draft_revision', 2);

        Http::assertNothingSent();
        $this->assertDatabaseCount('ai_messages', 0);
    }

    public function test_version_restore_creates_a_new_version_and_keeps_older_history(): void
    {
        $user = $this->creator();
        $conversation = $user->aiConversations()->create([
            'draft_data' => $this->draft(),
            'draft_revision' => 1,
        ]);
        $version = $conversation->versions()->create([
            'created_by' => $user->id,
            'version_number' => 1,
            'description' => 'Première version',
            'data' => $this->draft(),
        ]);

        $this->actingAs($user)
            ->postJson(route('ai.conversations.versions.restore', [$conversation, $version]), [
                'expected_revision' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('conversation.draft_revision', 2)
            ->assertJsonCount(2, 'conversation.versions');

        $this->assertDatabaseCount('survey_versions', 2);
        $restored = $conversation->versions()->where('version_number', 2)->sole();
        $this->assertSame($version->data, $restored->data);
        $this->assertNotNull($restored->message_id);
    }

    public function test_valid_document_is_stored_privately_and_queued(): void
    {
        Queue::fake();
        $user = $this->creator();
        $conversation = $user->aiConversations()->create(['draft_data' => $this->draft()]);
        $pdf = UploadedFile::fake()->create('reference.pdf', 10, 'application/pdf');

        $this->actingAs($user)
            ->postJson(route('ai.conversations.files.store', $conversation), [
                'file' => $pdf,
            ])
            ->assertAccepted()
            ->assertJsonPath('file.processing_status', 'pending');

        $this->assertDatabaseCount('ai_conversation_files', 1);
        Queue::assertPushed(ProcessAiConversationFile::class);
    }

    public function test_explicit_survey_save_attaches_an_unsaved_conversation(): void
    {
        $user = $this->creator();
        $conversation = $user->aiConversations()->create(['draft_data' => $this->draft()]);

        $response = $this->actingAs($user)->postJson(route('surveys.store'), [
            'data' => $this->draft(),
            'access_mode' => Survey::ACCESS_PUBLIC,
            'single_use' => false,
            'ai_conversation_id' => $conversation->id,
        ]);

        $survey = Survey::query()->sole();
        $response->assertRedirect(route('surveys.show', $survey));
        $this->assertSame($survey->id, $conversation->refresh()->survey_id);
        $this->assertSame(1, $conversation->draft_revision);
    }

    private function creator(): User
    {
        Role::findOrCreate(User::ROLE_CREATOR, 'web');
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(User::ROLE_CREATOR);

        return $user;
    }

    private function draft(): array
    {
        return [
            'title' => 'Big Data',
            'pages' => [[
                'name' => 'page1',
                'elements' => [[
                    'name' => 'q1',
                    'type' => 'text',
                    'title' => 'Définir le Big Data.',
                ]],
            ]],
        ];
    }
}
