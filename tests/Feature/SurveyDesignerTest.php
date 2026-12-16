<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\SurveyVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SurveyDesignerTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_open_the_designer_with_existing_survey_data(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $data = [
            'title' => 'Questionnaire',
            'pages' => [['name' => 'page1', 'elements' => [['name' => 'question1', 'type' => 'text']]]],
        ];
        $survey = $owner->surveys()->create([
            'data' => $data,
            'access_mode' => 'protected',
            'single_use' => true,
        ]);

        $this->actingAs($owner)
            ->get(route('surveys.designer', $survey))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('surveys/designer')
                ->where('survey.id', $survey->id)
                ->where('survey.data', $data)
                ->where('survey.access_mode', 'protected')
                ->where('survey.single_use', true));
    }

    public function test_designer_requires_authentication_and_update_permission(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $survey = $owner->surveys()->create([
            'data' => ['title' => 'Questionnaire'],
            'access_mode' => 'public',
            'single_use' => false,
        ]);

        $this->get(route('surveys.designer', $survey))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['is_active' => true]))
            ->get(route('surveys.designer', $survey))
            ->assertForbidden();
    }

    public function test_new_survey_with_initial_question_can_be_opened_in_designer(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        Role::findOrCreate(User::ROLE_CREATOR);
        $user->assignRole(User::ROLE_CREATOR);
        $data = [
            'title' => 'Nouveau',
            'description' => 'Description',
            'pages' => [['name' => 'page1', 'elements' => [['name' => 'question1', 'type' => 'text', 'title' => 'Votre question']]]],
        ];

        $this->actingAs($user)->post(route('surveys.store'), [
            'data' => $data,
            'access_mode' => 'public',
            'single_use' => false,
        ])->assertRedirect();

        $survey = $user->surveys()->sole();
        $this->get(route('surveys.designer', $survey))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('survey.data', $data));
    }

    public function test_survey_is_updated_through_the_designer_instead_of_a_separate_edit_page(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $survey = $owner->surveys()->create([
            'data' => [
                'title' => 'Avant',
                'pages' => [['name' => 'page1', 'elements' => [['name' => 'question1', 'type' => 'text']]]],
            ],
            'access_mode' => 'public',
            'single_use' => true,
        ]);
        $data = $survey->data;
        $data['title'] = 'Après';
        $data['description'] = 'Description modifiée';

        $this->actingAs($owner)
            ->get(route('surveys.show', $survey).'/edit')
            ->assertNotFound();
        $this->get(route('surveys.designer', $survey))->assertOk();
        $this->put(route('surveys.update', $survey), ['data' => $data])
            ->assertRedirect(route('surveys.show', $survey));

        $this->assertSame($data, $survey->refresh()->data);
        $this->assertTrue($survey->single_use);
    }

    public function test_autosave_returns_json_and_preserves_settings(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $survey = $owner->surveys()->create([
            'data' => ['pages' => [['name' => 'page1', 'elements' => [['name' => 'q1', 'type' => 'text']]]]],
            'access_mode' => 'protected',
            'single_use' => true,
        ]);
        $data = $survey->data;
        $data['title'] = 'Enregistré automatiquement';
        $data['theme'] = ['themeName' => 'default', 'colorPalette' => 'dark'];

        $this->actingAs($owner)->putJson(route('surveys.update', $survey), ['data' => $data])
            ->assertOk()->assertExactJson(['saved' => true]);
        $this->assertSame($data, $survey->refresh()->data);
        $this->assertSame('protected', $survey->access_mode);
        $this->assertTrue($survey->single_use);

        $this->putJson(route('surveys.update', $survey), ['data' => ['pages' => []]])
            ->assertUnprocessable()->assertJsonValidationErrors('data');
        $this->assertSame($data, $survey->refresh()->data);

        $this->actingAs(User::factory()->create(['is_active' => true]))
            ->putJson(route('surveys.update', $survey), ['data' => $data])
            ->assertForbidden();
    }

    public function test_ai_generation_can_be_applied_and_versions_can_be_restored(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $survey = $owner->surveys()->create([
            'data' => [
                'title' => 'Avant',
                'pages' => [['name' => 'page1', 'elements' => [['name' => 'q1', 'type' => 'text']]]],
            ],
            'access_mode' => 'public',
            'single_use' => false,
        ]);
        $generated = [
            'title' => 'Après',
            'pages' => [['name' => 'page1', 'elements' => [['name' => 'q2', 'type' => 'rating', 'title' => 'Note']]]],
        ];

        $this->actingAs($owner)
            ->postJson(route('surveys.ai.apply', $survey), [
                'data' => $generated,
                'prompt' => 'Créer une question de satisfaction',
                'source_type' => 'prompt',
            ])
            ->assertOk()
            ->assertJsonPath('saved', true)
            ->assertJsonPath('version', 1);

        $this->assertSame($generated, $survey->refresh()->data);
        $this->assertDatabaseHas('survey_versions', [
            'survey_id' => $survey->id,
            'version' => 1,
            'source_type' => 'prompt',
        ]);

        $version = SurveyVersion::where('survey_id', $survey->id)->firstOrFail();
        $this->postJson(route('surveys.versions.restore', [$survey, $version]))
            ->assertOk()
            ->assertJsonPath('saved', true)
            ->assertJsonPath('version', 2);
        $this->assertSame($generated, $survey->refresh()->data);
    }

    public function test_ai_generation_requires_configured_openai_key(): void
    {
        config(['services.openai.key' => null]);
        $owner = User::factory()->create(['is_active' => true]);
        $survey = $owner->surveys()->create([
            'data' => ['pages' => [['name' => 'page1', 'elements' => [['name' => 'q1', 'type' => 'text']]]]],
            'access_mode' => 'public',
            'single_use' => false,
        ]);

        $this->actingAs($owner)
            ->postJson(route('surveys.ai.generate', $survey), ['prompt' => 'Créer un sondage'])
            ->assertStatus(503)
            ->assertJsonFragment(['message' => 'OPENAI_API_KEY n’est pas configurée.']);
    }
}
