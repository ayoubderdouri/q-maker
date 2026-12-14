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
}
