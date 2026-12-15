<?php

namespace Tests\Unit\Services;

use App\Services\Ai\SurveyOperationService;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SurveyOperationServiceTest extends TestCase
{
    #[Test]
    public function it_applies_targeted_survey_js_operations(): void
    {
        $draft = [
            'title' => 'Big Data',
            'pages' => [[
                'name' => 'page1',
                'elements' => [
                    ['name' => 'q1', 'type' => 'text', 'title' => 'Définir Big Data'],
                    ['name' => 'q2', 'type' => 'radiogroup', 'title' => 'Choisir', 'choices' => ['A', 'B']],
                ],
            ]],
        ];

        $result = app(SurveyOperationService::class)->apply($draft, [
            [
                'type' => 'update_question',
                'question' => 'q1',
                'patch' => ['title' => 'Expliquez les 3V'],
            ],
            [
                'type' => 'update_options',
                'question' => 'q2',
                'choices' => ['Volume', 'Vélocité'],
            ],
            [
                'type' => 'add_questions',
                'questions' => [[
                    'name' => 'q3',
                    'type' => 'comment',
                    'title' => 'Citez un cas d’usage',
                ]],
            ],
            [
                'type' => 'delete_questions',
                'questions' => ['q1'],
            ],
        ]);

        $this->assertSame('q2', $result['pages'][0]['elements'][0]['name']);
        $this->assertSame(['Volume', 'Vélocité'], $result['pages'][0]['elements'][0]['choices']);
        $this->assertSame('q3', $result['pages'][0]['elements'][1]['name']);
    }

    #[Test]
    public function it_rejects_an_unknown_question_without_mutating_data(): void
    {
        $this->expectException(ValidationException::class);

        app(SurveyOperationService::class)->apply([
            'pages' => [[
                'name' => 'page1',
                'elements' => [['name' => 'q1', 'type' => 'text']],
            ]],
        ], [[
            'type' => 'update_question',
            'question' => 'missing',
            'patch' => ['title' => 'Invalid'],
        ]]);
    }

    #[Test]
    public function it_rejects_duplicate_new_question_names_without_partial_mutation(): void
    {
        $draft = [
            'pages' => [[
                'name' => 'page1',
                'elements' => [['name' => 'q1', 'type' => 'text']],
            ]],
        ];

        try {
            app(SurveyOperationService::class)->apply($draft, [
                [
                    'type' => 'add_questions',
                    'questions' => [[
                        'name' => 'q1',
                        'type' => 'radiogroup',
                        'choices' => ['A', 'B'],
                        'correctAnswer' => 'A',
                    ]],
                ],
            ]);
            $this->fail('Expected validation exception.');
        } catch (ValidationException) {
            $this->assertSame('q1', $draft['pages'][0]['elements'][0]['name']);
            $this->assertCount(1, $draft['pages'][0]['elements']);
        }
    }

    #[Test]
    public function it_rejects_invalid_survey_js_question_types_and_choices(): void
    {
        $this->expectException(ValidationException::class);

        app(SurveyOperationService::class)->apply([
            'pages' => [[
                'name' => 'page1',
                'elements' => [['name' => 'q1', 'type' => 'text']],
            ]],
        ], [[
            'type' => 'add_questions',
            'questions' => [[
                'name' => 'q2',
                'type' => 'invented-question',
                'choices' => ['Same', 'Same'],
            ]],
        ]]);
    }

    #[Test]
    public function it_rejects_answers_that_are_not_present_in_options(): void
    {
        $this->expectException(ValidationException::class);

        app(SurveyOperationService::class)->apply([], [[
            'type' => 'create_survey',
            'survey' => [
                'pages' => [[
                    'name' => 'page1',
                    'elements' => [[
                        'name' => 'q1',
                        'type' => 'radiogroup',
                        'title' => 'Quel protocole est sécurisé ?',
                        'choices' => ['HTTPS', 'Telnet'],
                        'correctAnswer' => 'FTP',
                    ]],
                ]],
            ],
        ]]);
    }

    #[Test]
    public function it_rejects_replacing_an_existing_quiz(): void
    {
        $this->expectException(ValidationException::class);

        app(SurveyOperationService::class)->apply([
            'pages' => [[
                'name' => 'page1',
                'elements' => [['name' => 'q1', 'type' => 'text']],
            ]],
        ], [[
            'type' => 'create_survey',
            'survey' => [
                'pages' => [[
                    'name' => 'page1',
                    'elements' => [['name' => 'new-q1', 'type' => 'text']],
                ]],
            ],
        ]]);
    }

    #[Test]
    public function it_rejects_an_unknown_target_page_without_changing_questions(): void
    {
        $this->expectException(ValidationException::class);

        app(SurveyOperationService::class)->apply([
            'pages' => [['name' => 'page1', 'elements' => [['name' => 'q1', 'type' => 'text']]]],
        ], [[
            'type' => 'add_questions',
            'page' => 'missing-page',
            'questions' => [['name' => 'q2', 'type' => 'text', 'title' => 'Deuxième question']],
        ]]);
    }

    #[Test]
    public function generated_choice_questions_require_valid_answers(): void
    {
        $this->expectException(ValidationException::class);

        app(SurveyOperationService::class)->apply([
            'pages' => [['name' => 'page1', 'elements' => [['name' => 'q1', 'type' => 'text']]]],
        ], [[
            'type' => 'add_questions',
            'questions' => [[
                'name' => 'q2',
                'type' => 'radiogroup',
                'title' => 'Quelle option est correcte ?',
                'choices' => ['A', 'B'],
            ]],
        ]]);
    }

    #[Test]
    public function generated_questions_cannot_duplicate_existing_titles(): void
    {
        $this->expectException(ValidationException::class);

        app(SurveyOperationService::class)->apply([
            'pages' => [[
                'name' => 'page1',
                'elements' => [[
                    'name' => 'q1',
                    'type' => 'text',
                    'title' => 'Définir le Big Data',
                ]],
            ]],
        ], [[
            'type' => 'add_questions',
            'questions' => [[
                'name' => 'q2',
                'type' => 'text',
                'title' => '  définir LE big data ',
            ]],
        ]]);
    }

    #[Test]
    public function generated_rating_answers_must_fit_the_scale(): void
    {
        $this->expectException(ValidationException::class);

        app(SurveyOperationService::class)->apply([], [[
            'type' => 'create_survey',
            'survey' => [
                'pages' => [[
                    'name' => 'page1',
                    'elements' => [[
                        'name' => 'q1',
                        'type' => 'rating',
                        'title' => 'Évaluez la réponse',
                        'rateMin' => 1,
                        'rateMax' => 5,
                        'correctAnswer' => 6,
                    ]],
                ]],
            ],
        ]]);
    }
}
