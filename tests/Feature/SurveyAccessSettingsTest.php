<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SurveyAccessSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_save_access_settings_without_changing_the_questionnaire(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $survey = $this->surveyFor($owner);
        $data = $survey->data;

        $this->actingAs($owner)
            ->patch(route('surveys.access-settings.update', $survey), [
                'access_mode' => 'protected',
                'single_use' => true,
            ])
            ->assertRedirect(route('surveys.show', ['survey' => $survey, 'tab' => 'participants']));

        $survey->refresh();
        $this->assertSame($data, $survey->data);
        $this->assertSame('protected', $survey->access_mode);
        $this->assertTrue($survey->single_use);
    }

    public function test_questionnaire_updates_do_not_overwrite_access_settings(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $survey = $this->surveyFor($owner);
        $survey->update(['access_mode' => 'protected', 'single_use' => true]);
        $data = $survey->data;
        $data['title'] = 'Modifié';

        $this->actingAs($owner)
            ->put(route('surveys.update', $survey), ['data' => $data])
            ->assertRedirect(route('surveys.show', $survey));

        $survey->refresh();
        $this->assertSame($data, $survey->data);
        $this->assertSame('protected', $survey->access_mode);
        $this->assertTrue($survey->single_use);
    }

    public function test_protecting_a_published_survey_requires_a_participant(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $survey = $this->surveyFor($owner);
        $survey->update(['is_published' => true]);
        $settings = ['access_mode' => 'protected', 'single_use' => false];

        $this->actingAs($owner)
            ->patch(route('surveys.access-settings.update', $survey), $settings)
            ->assertSessionHasErrors('access_mode');
        $this->assertSame('public', $survey->refresh()->access_mode);

        $this->post(route('surveys.participants.store', $survey), [
            'participants' => [['name' => 'Participant', 'email' => 'participant@example.test']],
        ])->assertSessionHasNoErrors();
        $this->patch(route('surveys.access-settings.update', $survey), $settings)
            ->assertSessionHasNoErrors();
        $this->assertSame('protected', $survey->refresh()->access_mode);
    }

    public function test_access_settings_require_permission_and_valid_values(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $survey = $this->surveyFor($owner);
        $settings = ['access_mode' => 'protected', 'single_use' => true];

        $this->patch(route('surveys.access-settings.update', $survey), $settings)
            ->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['is_active' => true]))
            ->patch(route('surveys.access-settings.update', $survey), $settings)
            ->assertForbidden();
        $this->actingAs($owner)
            ->patch(route('surveys.access-settings.update', $survey), [
                'access_mode' => 'invalid',
                'single_use' => 'invalid',
            ])->assertSessionHasErrors(['access_mode', 'single_use']);
        $this->assertSame('public', $survey->refresh()->access_mode);
    }

    private function surveyFor(User $owner): Survey
    {
        return $owner->surveys()->create([
            'data' => [
                'title' => 'Questionnaire',
                'pages' => [['name' => 'page1', 'elements' => [['name' => 'question1', 'type' => 'text']]]],
            ],
            'access_mode' => 'public',
            'single_use' => false,
        ]);
    }
}
