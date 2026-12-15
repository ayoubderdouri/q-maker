<?php

namespace Tests\Feature;

use App\Jobs\ProcessAiConversationFile;
use App\Models\AiConversation;
use App\Models\AiTokenUsage;
use App\Models\Survey;
use App\Models\SurveyVersion;
use App\Models\User;
use App\Services\Ai\ConversationContextService;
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

    public function test_multiple_turns_use_latest_draft_and_preserve_unrelated_questions(): void
    {
        config()->set('ai.openai.api_key', 'test-key');
        config()->set('ai.openai.model', 'test-model');
        $user = $this->creator();
        $initial = $this->multiQuestionDraft();
        $conversation = $user->aiConversations()->create([
            'title' => 'Sécurité réseau',
            'draft_data' => $initial,
        ]);

        Http::fakeSequence('*/responses')
            ->push($this->aiResponse([
                'type' => 'add_questions',
                'page' => 'page1',
                'questions' => [[
                    'name' => 'q3',
                    'type' => 'text',
                    'title' => 'Expliquez le principe du moindre privilège.',
                ]],
            ], 'Question ajoutée.'))
            ->push($this->aiResponse([
                'type' => 'update_options',
                'question' => 'q1',
                'choices' => ['HTTPS', 'Telnet'],
                'correct_answer' => 'HTTPS',
            ], 'Options mises à jour.'))
            ->push($this->aiResponse([
                'type' => 'delete_questions',
                'questions' => ['q2'],
            ], 'Question supprimée.'));

        $first = $this->actingAs($user)
            ->postJson(route('ai.conversations.messages.store', $conversation), [
                'content' => 'Ajoute une question.',
                'draft_data' => $initial,
                'expected_revision' => 0,
            ])
            ->assertOk()
            ->json('conversation');

        $this->assertSame(3, count($first['draft_data']['pages'][0]['elements']));
        $this->assertSame('q1', $first['draft_data']['pages'][0]['elements'][0]['name']);
        $this->assertSame('q2', $first['draft_data']['pages'][0]['elements'][1]['name']);

        $second = $this->actingAs($user)
            ->postJson(route('ai.conversations.messages.store', $conversation), [
                'content' => 'Change les options de la première question et conserve la bonne réponse.',
                'draft_data' => $first['draft_data'],
                'expected_revision' => $first['draft_revision'],
            ])
            ->assertOk()
            ->json('conversation');

        $third = $this->actingAs($user)
            ->postJson(route('ai.conversations.messages.store', $conversation), [
                'content' => 'Supprime la question q2.',
                'draft_data' => $second['draft_data'],
                'expected_revision' => $second['draft_revision'],
            ])
            ->assertOk()
            ->json('conversation');

        $elements = collect($third['draft_data']['pages'][0]['elements'])->keyBy('name');
        $this->assertSame(['q1', 'q3'], $elements->keys()->all());
        $this->assertSame('HTTPS', $elements['q1']['correctAnswer']);
        $this->assertSame('Expliquez le principe du moindre privilège.', $elements['q3']['title']);
        $this->assertDatabaseCount('survey_versions', 3);

        Http::assertSent(function ($request): bool {
            $input = collect($request->data()['input'] ?? [])
                ->pluck('content')
                ->implode("\n");

            return str_contains($input, 'Expliquez le principe du moindre privilège.')
                && str_contains($input, '"correctAnswer":"HTTPS"');
        });
    }

    public function test_invalid_operation_does_not_change_draft_or_create_version(): void
    {
        config()->set('ai.openai.api_key', 'test-key');
        config()->set('ai.openai.model', 'test-model');
        $user = $this->creator();
        $draft = $this->draft();
        $conversation = $user->aiConversations()->create(['draft_data' => $draft]);

        Http::fake([
            '*/responses' => $this->aiResponse([
                'type' => 'update_question',
                'question' => 'missing-question',
                'patch' => ['title' => 'Ne doit pas être appliqué.'],
            ]),
        ]);

        $this->actingAs($user)
            ->postJson(route('ai.conversations.messages.store', $conversation), [
                'content' => 'Modifie la question manquante.',
                'draft_data' => $draft,
                'expected_revision' => 0,
            ])
            ->assertUnprocessable();

        $conversation->refresh();
        $this->assertSame(0, $conversation->draft_revision);
        $this->assertSame($draft, $conversation->draft_data);
        $this->assertDatabaseCount('survey_versions', 0);
        $this->assertDatabaseHas('ai_messages', [
            'conversation_id' => $conversation->id,
            'status' => 'failed',
        ]);
    }

    public function test_generation_must_respect_requested_question_count(): void
    {
        config()->set('ai.openai.api_key', 'test-key');
        config()->set('ai.openai.model', 'test-model');
        $user = $this->creator();
        $placeholder = $this->placeholderDraft();
        $conversation = $user->aiConversations()->create(['draft_data' => $placeholder]);

        Http::fake([
            '*/responses' => $this->aiResponse([
                'type' => 'create_survey',
                'survey' => [
                    'title' => 'Big Data',
                    'pages' => [[
                        'name' => 'page1',
                        'elements' => [[
                            'name' => 'big-data-1',
                            'type' => 'radiogroup',
                            'title' => 'Quel volume définit le Big Data ?',
                            'choices' => ['Très grand', 'Très petit'],
                            'correctAnswer' => 'Très grand',
                        ]],
                    ]],
                ],
            ]),
        ]);

        $this->actingAs($user)
            ->postJson(route('ai.conversations.messages.store', $conversation), [
                'content' => 'Crée un quiz sur le Big Data avec 2 questions.',
                'draft_data' => $placeholder,
                'expected_revision' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Le nombre final de questions doit être exactement 2.');

        $this->assertSame($placeholder, $conversation->refresh()->draft_data);
        $this->assertDatabaseCount('survey_versions', 0);
    }

    public function test_generation_creates_a_valid_numbered_survey_js_quiz(): void
    {
        config()->set('ai.openai.api_key', 'test-key');
        config()->set('ai.openai.model', 'test-model');
        $user = $this->creator();
        $placeholder = $this->placeholderDraft();
        $conversation = $user->aiConversations()->create(['draft_data' => $placeholder]);

        Http::fake([
            '*/responses' => $this->aiResponse([
                'type' => 'create_survey',
                'survey' => [
                    'title' => 'Big Data',
                    'pages' => [[
                        'name' => 'page1',
                        'elements' => [
                            [
                                'name' => 'q1',
                                'type' => 'radiogroup',
                                'title' => 'Quelle caractéristique décrit le volume ?',
                                'choices' => ['Grande quantité de données', 'Latence faible'],
                                'correctAnswer' => 'Grande quantité de données',
                            ],
                            [
                                'name' => 'q2',
                                'type' => 'boolean',
                                'title' => 'La vélocité concerne la vitesse de production des données.',
                                'correctAnswer' => true,
                            ],
                        ],
                    ]],
                ],
            ]),
        ]);

        $this->actingAs($user)
            ->postJson(route('ai.conversations.messages.store', $conversation), [
                'content' => 'Crée un quiz débutant sur le Big Data avec 2 questions.',
                'draft_data' => $placeholder,
                'expected_revision' => 0,
            ])
            ->assertOk()
            ->assertJsonPath('conversation.draft_data.pages.0.elements.0.name', 'q1')
            ->assertJsonPath('conversation.draft_data.pages.0.elements.1.name', 'q2');

        $this->assertDatabaseCount('survey_versions', 1);
    }

    public function test_generation_rejects_a_type_that_was_not_requested(): void
    {
        config()->set('ai.openai.api_key', 'test-key');
        config()->set('ai.openai.model', 'test-model');
        $user = $this->creator();
        $placeholder = $this->placeholderDraft();
        $conversation = $user->aiConversations()->create(['draft_data' => $placeholder]);

        Http::fake([
            '*/responses' => $this->aiResponse([
                'type' => 'create_survey',
                'survey' => [
                    'title' => 'Réseaux',
                    'pages' => [[
                        'name' => 'page1',
                        'elements' => [[
                            'name' => 'q1',
                            'type' => 'boolean',
                            'title' => 'HTTPS chiffre les échanges.',
                            'correctAnswer' => true,
                        ]],
                    ]],
                ],
            ]),
        ]);

        $this->actingAs($user)
            ->postJson(route('ai.conversations.messages.store', $conversation), [
                'content' => 'Crée un quiz QCM avec 1 question.',
                'draft_data' => $placeholder,
                'expected_revision' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Le type de question q1 ne respecte pas le type demandé.');

        $this->assertSame($placeholder, $conversation->refresh()->draft_data);
        $this->assertDatabaseCount('survey_versions', 0);
    }

    public function test_context_summary_keeps_recent_messages_and_important_draft_answers(): void
    {
        config()->set('ai.recent_messages', 4);
        config()->set('ai.summarize_after_messages', 4);
        config()->set('ai.openai.api_key', 'test-key');
        config()->set('ai.openai.model', 'test-model');
        $user = $this->creator();
        $conversation = $user->aiConversations()->create([
            'draft_data' => $this->multiQuestionDraft(),
        ]);
        foreach (range(1, 6) as $index) {
            $conversation->messages()->create([
                'role' => $index % 2 === 0 ? 'assistant' : 'user',
                'content' => "Message contextuel {$index}",
                'status' => 'completed',
            ]);
        }

        Http::fake([
            '*/responses' => [
                'output' => [[
                    'content' => [[
                        'type' => 'output_text',
                        'text' => json_encode([
                            'summary' => 'Conserver 10 questions difficiles et l’identifiant q1.',
                        ], JSON_THROW_ON_ERROR),
                    ]],
                ]],
                'usage' => [],
            ],
        ]);

        $input = app(ConversationContextService::class)->build($conversation);
        $context = collect($input)->pluck('content')->implode("\n");

        $this->assertStringContainsString('Conserver 10 questions difficiles', $context);
        $this->assertStringContainsString('Message contextuel 3', $context);
        $this->assertStringContainsString('Message contextuel 6', $context);
        $this->assertStringNotContainsString('Message contextuel 1', $context);
        $this->assertStringContainsString('"correctAnswer":"HTTPS"', $context);
        $this->assertSame(1, Http::recorded()->count());

        $conversation->messages()->create([
            'role' => 'user',
            'content' => 'Message contextuel 7',
            'status' => 'completed',
        ]);
        $nextInput = app(ConversationContextService::class)->build($conversation);
        $nextContext = collect($nextInput)->pluck('content')->implode("\n");
        $this->assertStringContainsString('Message contextuel 4', $nextContext);
        $this->assertStringContainsString('Message contextuel 7', $nextContext);

        $secondSummaryRequest = Http::recorded()->all()[1][0]->data()['input'][0]['content'];
        $this->assertStringNotContainsString('Message contextuel 1', $secondSummaryRequest);
        $this->assertSame(2, Http::recorded()->count());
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

    private function multiQuestionDraft(): array
    {
        return [
            'title' => 'Sécurité réseau',
            'pages' => [[
                'name' => 'page1',
                'elements' => [
                    [
                        'name' => 'q1',
                        'type' => 'radiogroup',
                        'title' => 'Quel protocole chiffre le Web ?',
                        'choices' => ['HTTP', 'HTTPS'],
                        'correctAnswer' => 'HTTPS',
                    ],
                    [
                        'name' => 'q2',
                        'type' => 'boolean',
                        'title' => 'Un pare-feu peut filtrer le trafic.',
                        'correctAnswer' => true,
                    ],
                ],
            ]],
        ];
    }

    private function placeholderDraft(): array
    {
        return [
            'title' => 'Nouveau survey',
            'description' => '',
            'pages' => [[
                'name' => 'page1',
                'elements' => [[
                    'type' => 'text',
                    'name' => 'question1',
                    'title' => 'Votre question',
                ]],
            ]],
        ];
    }

    private function aiResponse(array $operation, string $message = 'Modification acceptée.'): array
    {
        return [
            'output' => [[
                'content' => [[
                    'type' => 'output_text',
                    'text' => json_encode([
                        'assistant_message' => $message,
                        'description' => $message,
                        'operations' => [$operation],
                    ], JSON_THROW_ON_ERROR),
                ]],
            ]],
            'usage' => [
                'input_tokens' => 100,
                'output_tokens' => 20,
            ],
        ];
    }
}
