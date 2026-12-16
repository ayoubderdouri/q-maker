<?php

namespace Tests\Feature;

use App\Models\User;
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
}
