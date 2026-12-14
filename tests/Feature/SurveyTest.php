<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SurveyTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_manage_surveys(): void
    {
        $this->get(route('surveys.index'))->assertRedirect(route('login'));
    }

    public function test_users_only_see_their_own_surveys(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $ownSurvey = $this->createSurvey($user, 'Mon questionnaire');
        $this->createSurvey($otherUser, 'Questionnaire privé');

        $response = $this->actingAs($user)->get(route('surveys.index'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('surveys/index')
                ->has('surveys', 1)
                ->where('surveys.0.id', $ownSurvey->id));
    }

    public function test_user_can_create_a_survey(): void
    {
        $user = User::factory()->create();
        $payload = $this->validPayload();

        $response = $this->actingAs($user)->post(route('surveys.store'), $payload);

        $survey = Survey::query()->sole();
        $response->assertRedirect(route('surveys.show', $survey));
        $this->assertTrue($survey->user()->is($user));
        $this->assertTrue($survey->require_auth);
        $this->assertSame('Satisfaction', $survey->data['title']);
        $this->assertCount(2, $survey->data['pages'][0]['elements']);
    }

    public function test_survey_requires_at_least_one_question(): void
    {
        $user = User::factory()->create();
        $payload = $this->validPayload();
        $payload['data']['pages'][0]['elements'] = [];

        $response = $this->actingAs($user)
            ->from(route('surveys.create'))
            ->post(route('surveys.store'), $payload);

        $response->assertRedirect(route('surveys.create'))
            ->assertSessionHasErrors('data');
        $this->assertDatabaseEmpty('surveys');
    }

    public function test_owner_can_update_and_delete_a_survey(): void
    {
        $user = User::factory()->create();
        $survey = $this->createSurvey($user, 'Avant');
        $payload = $this->validPayload();
        $payload['data']['title'] = 'Après';

        $this->actingAs($user)
            ->put(route('surveys.update', $survey), $payload)
            ->assertRedirect(route('surveys.show', $survey));
        $this->assertSame('Après', $survey->refresh()->data['title']);

        $this->delete(route('surveys.destroy', $survey))
            ->assertRedirect(route('surveys.index'));
        $this->assertDatabaseMissing('surveys', ['id' => $survey->id]);
    }

    public function test_users_cannot_access_another_users_survey(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $survey = $this->createSurvey($owner);

        $this->actingAs($otherUser)
            ->get(route('surveys.show', $survey))
            ->assertForbidden();
        $this->actingAs($otherUser)
            ->put(route('surveys.update', $survey), $this->validPayload())
            ->assertForbidden();
        $this->actingAs($otherUser)
            ->delete(route('surveys.destroy', $survey))
            ->assertForbidden();
    }

    /**
     * @return array{data: array{title: string, description: string, pages: array<int, array{ name: string, elements: array<int, array<string, mixed>>}>}, require_auth: bool}
     */
    private function validPayload(): array
    {
        return [
            'data' => [
                'title' => 'Satisfaction',
                'description' => 'Quelques questions rapides.',
                'pages' => [
                    [
                        'name' => 'page1',
                        'elements' => [
                            [
                                'name' => 'name',
                                'title' => 'Votre nom ?',
                                'type' => 'text',
                                'isRequired' => true,
                            ],
                            [
                                'name' => 'channel',
                                'title' => 'Quel canal préférez-vous ?',
                                'type' => 'radiogroup',
                                'choices' => ['Email', 'Téléphone'],
                            ],
                        ],
                    ],
                ],
            ],
            'require_auth' => true,
        ];
    }

    private function createSurvey(User $user, string $title = 'Questionnaire'): Survey
    {
        $payload = $this->validPayload();
        $payload['data']['title'] = $title;

        return $user->surveys()->create([
            'data' => $payload['data'],
            'require_auth' => $payload['require_auth'],
        ]);
    }
}
