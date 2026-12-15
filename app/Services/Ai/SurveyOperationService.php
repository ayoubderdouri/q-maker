<?php

namespace App\Services\Ai;

use Illuminate\Validation\ValidationException;

class SurveyOperationService
{
    /**
     * @var list<string>
     */
    private const SUPPORTED_TYPES = [
        'boolean',
        'buttongroup',
        'carousel',
        'checkbox',
        'comment',
        'dropdown',
        'expression',
        'file',
        'html',
        'imagepicker',
        'matrix',
        'matrixdropdown',
        'matrixdynamic',
        'multipletext',
        'panel',
        'paneldynamic',
        'radiogroup',
        'ranking',
        'rating',
        'signaturepad',
        'tagbox',
        'text',
    ];

    /**
     * @var list<string>
     */
    private const CHOICE_TYPES = [
        'checkbox',
        'buttongroup',
        'dropdown',
        'imagepicker',
        'radiogroup',
        'ranking',
        'tagbox',
    ];

    /**
     * @var list<string>
     */
    private const MULTI_ANSWER_TYPES = ['checkbox', 'ranking', 'tagbox'];

    /**
     * @param  array<string, mixed>  $draft
     * @param  list<mixed>  $operations
     * @return array<string, mixed>
     */
    public function apply(array $draft, array $operations): array
    {
        foreach ($operations as $operation) {
            if (! is_array($operation)) {
                $this->invalid('Chaque opération doit être un objet.');
            }
            $type = $operation['type'] ?? null;
            if (! is_string($type)) {
                $this->invalid('Chaque opération doit avoir un type.');
            }

            $draft = match ($type) {
                'create_survey' => $this->createSurvey($draft, $operation),
                'add_questions' => $this->addQuestions($draft, $operation),
                'update_question' => $this->updateQuestion($draft, $operation),
                'delete_questions' => $this->deleteQuestions($draft, $operation),
                'update_options' => $this->updateOptions($draft, $operation),
                'update_survey_metadata' => $this->updateMetadata($draft, $operation),
                default => $this->invalid("Opération non prise en charge : {$type}."),
            };

            $this->validateSurvey($draft);
        }

        return $draft;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function validate(array $data): void
    {
        $this->validateSurvey($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function questionCount(array $data): int
    {
        $count = 0;
        $walk = function (mixed $elements) use (&$walk, &$count): void {
            if (! is_array($elements)) {
                return;
            }
            foreach ($elements as $element) {
                if (! is_array($element)) {
                    continue;
                }
                if (($element['type'] ?? null) !== 'panel') {
                    $count++;
                }
                $walk($element['elements'] ?? null);
            }
        };

        $walk($data['elements'] ?? null);
        foreach ((array) ($data['pages'] ?? []) as $page) {
            if (is_array($page)) {
                $walk($page['elements'] ?? null);
            }
        }

        return $count;
    }

    /**
     * @param  array<string, mixed>  $currentDraft
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function createSurvey(array $currentDraft, array $operation): array
    {
        if (! $this->isEmptyOrPlaceholderDraft($currentDraft)) {
            $this->invalid('La création complète n’est autorisée que sur un brouillon vide.');
        }

        $data = $operation['survey'] ?? null;
        if (! is_array($data)) {
            $this->invalid('La création du survey nécessite un objet survey.');
        }

        $this->validateSurvey($data, true);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function addQuestions(array $draft, array $operation): array
    {
        $questions = $operation['questions'] ?? null;
        if (! is_array($questions) || $questions === []) {
            $this->invalid('Aucune question à ajouter.');
        }
        $questions = array_values($questions);
        $this->validateAddedQuestions($questions);

        $targetPage = $operation['page'] ?? null;
        if (! is_array($draft['pages'] ?? null) || $draft['pages'] === []) {
            $draft['pages'] = [['name' => 'page1', 'elements' => []]];
        }

        $pageIndex = 0;
        if (is_string($targetPage)) {
            $pageFound = false;
            foreach ($draft['pages'] as $index => $page) {
                if (($page['name'] ?? null) === $targetPage) {
                    $pageIndex = $index;
                    $pageFound = true;
                    break;
                }
            }
            if (! $pageFound) {
                $this->invalid("Page introuvable : {$targetPage}.");
            }
        }

        if (! isset($draft['pages'][$pageIndex]['elements']) || ! is_array($draft['pages'][$pageIndex]['elements'])) {
            $draft['pages'][$pageIndex]['elements'] = [];
        }

        array_push($draft['pages'][$pageIndex]['elements'], ...$questions);

        return $draft;
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function updateQuestion(array $draft, array $operation): array
    {
        $name = $operation['question'] ?? null;
        $patch = $operation['patch'] ?? null;
        if (! is_string($name) || $name === '' || ! is_array($patch)) {
            $this->invalid('La modification de question est incomplète.');
        }

        unset($patch['name']);
        $updated = false;
        $this->walkElements($draft, function (array &$element) use ($name, $patch, &$updated): void {
            if (($element['name'] ?? null) === $name) {
                $element = array_replace($element, $patch);
                $updated = true;
            }
        });

        if (! $updated) {
            $this->invalid("Question introuvable : {$name}.");
        }

        return $draft;
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function deleteQuestions(array $draft, array $operation): array
    {
        $names = array_values(array_filter(
            (array) ($operation['questions'] ?? []),
            fn (mixed $name): bool => is_string($name) && $name !== '',
        ));
        if ($names === []) {
            $this->invalid('Aucune question à supprimer.');
        }

        $deleted = 0;
        $this->removeElements($draft, $names, $deleted);
        if ($deleted !== count($names)) {
            $this->invalid('Une ou plusieurs questions sont introuvables.');
        }

        return $draft;
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function updateOptions(array $draft, array $operation): array
    {
        $name = $operation['question'] ?? null;
        $choices = $operation['choices'] ?? null;
        if (! is_string($name) || ! is_array($choices)) {
            $this->invalid('La modification des options est incomplète.');
        }

        $patch = ['choices' => array_values($choices)];
        if (array_key_exists('correct_answer', $operation)) {
            $patch['correctAnswer'] = $operation['correct_answer'];
        }

        return $this->updateQuestion($draft, [
            'question' => $name,
            'patch' => $patch,
        ]);
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function updateMetadata(array $draft, array $operation): array
    {
        $patch = $operation['patch'] ?? null;
        if (! is_array($patch)) {
            $this->invalid('Les métadonnées sont invalides.');
        }

        foreach (array_intersect_key($patch, array_flip(['title', 'description', 'showQuestionNumbers', 'locale'])) as $key => $value) {
            $draft[$key] = $value;
        }

        return $draft;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validateSurvey(array $data, bool $requireChoiceAnswers = false): void
    {
        $names = [];
        $titles = [];
        $count = 0;
        $walk = function (mixed $elements) use (&$walk, &$names, &$titles, &$count, $requireChoiceAnswers): void {
            if (! is_array($elements)) {
                return;
            }

            foreach ($elements as $element) {
                if (! is_array($element)) {
                    $this->invalid('Un élément SurveyJS est invalide.');
                }

                $name = $element['name'] ?? null;
                $type = $element['type'] ?? null;
                if (! is_string($name) || $name === '' || ! is_string($type) || $type === '') {
                    $this->invalid('Chaque élément SurveyJS doit avoir un nom et un type valides.');
                }
                if (isset($names[$name])) {
                    $this->invalid("Nom de question dupliqué : {$name}.");
                }
                $names[$name] = true;
                if (! in_array($type, self::SUPPORTED_TYPES, true)) {
                    $this->invalid("Type de question SurveyJS non pris en charge : {$type}.");
                }

                $this->validateChoices($element, $name, $type, $requireChoiceAnswers);
                $this->validateBooleanAndRatingAnswers(
                    $element,
                    $name,
                    $type,
                    $requireChoiceAnswers,
                );
                if ($type !== 'panel') {
                    $count++;
                    $this->validateUniqueTitle($element, $titles, $name);
                }

                if (isset($element['elements']) && ! is_array($element['elements'])) {
                    $this->invalid("Les éléments imbriqués de {$name} sont invalides.");
                }
                $walk($element['elements'] ?? null);
            }
        };

        $walk($data['elements'] ?? null);
        $pages = $data['pages'] ?? [];
        if (! is_array($pages) || count($pages) > 100) {
            $this->invalid('Le nombre de pages est invalide.');
        }
        foreach ($pages as $page) {
            if (! is_array($page) || ! is_string($page['name'] ?? null)) {
                $this->invalid('Une page SurveyJS est invalide.');
            }
            $walk($page['elements'] ?? null);
        }

        if ($count === 0 || $count > 500) {
            $this->invalid('Le survey doit contenir entre 1 et 500 questions.');
        }
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function validateChoices(
        array $element,
        string $name,
        string $type,
        bool $requireAnswer = false,
    ): void {
        if (! in_array($type, self::CHOICE_TYPES, true)) {
            return;
        }

        $choices = $element['choices'] ?? null;
        if (! is_array($choices) || count($choices) < 2) {
            $this->invalid("La question {$name} doit contenir au moins deux options.");
        }

        $values = [];
        foreach ($choices as $choice) {
            $value = is_array($choice) ? ($choice['value'] ?? null) : $choice;
            if (! is_string($value) && ! is_int($value) && ! is_float($value) && ! is_bool($value)) {
                $this->invalid("Une option de {$name} a une valeur invalide.");
            }
            $key = get_debug_type($value).':'.(string) $value;
            if ($value === '' || isset($values[$key])) {
                $this->invalid("Les options de {$name} contiennent une valeur vide ou dupliquée.");
            }
            $values[$key] = $value;
        }

        if (! array_key_exists('correctAnswer', $element)) {
            if ($requireAnswer) {
                $this->invalid("La question {$name} doit définir une réponse attendue.");
            }

            return;
        }

        $answers = in_array($type, self::MULTI_ANSWER_TYPES, true)
            ? $element['correctAnswer']
            : [$element['correctAnswer']];
        if (! is_array($answers) || $answers === []) {
            $this->invalid("La réponse attendue de {$name} est invalide.");
        }
        $answerKeys = [];
        foreach ($answers as $answer) {
            $key = get_debug_type($answer).':'.(string) $answer;
            if (! isset($values[$key])) {
                $this->invalid("La réponse attendue de {$name} ne correspond à aucune option.");
            }
            if (isset($answerKeys[$key])) {
                $this->invalid("La réponse attendue de {$name} contient des doublons.");
            }
            $answerKeys[$key] = true;
        }
        if ($type === 'ranking' && count($answerKeys) !== count($values)) {
            $this->invalid("La réponse attendue de {$name} doit classer toutes les options.");
        }
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function validateBooleanAndRatingAnswers(
        array $element,
        string $name,
        string $type,
        bool $requireAnswer = false,
    ): void {
        if (! array_key_exists('correctAnswer', $element)) {
            if ($requireAnswer && in_array($type, ['boolean', 'rating'], true)) {
                $this->invalid("La question {$name} doit définir une réponse attendue.");
            }

            return;
        }

        if ($type === 'boolean' && ! is_bool($element['correctAnswer'])) {
            $this->invalid("La réponse attendue de {$name} doit être vraie ou fausse.");
        }
        if ($type === 'rating' && ! is_numeric($element['correctAnswer'])) {
            $this->invalid("La réponse attendue de {$name} doit être numérique.");
        }
        if ($type === 'rating') {
            $minimum = is_numeric($element['rateMin'] ?? null)
                ? (float) $element['rateMin']
                : 1;
            $maximum = is_numeric($element['rateMax'] ?? null)
                ? (float) $element['rateMax']
                : 5;
            if ((float) $element['correctAnswer'] < $minimum
                || (float) $element['correctAnswer'] > $maximum) {
                $this->invalid("La réponse attendue de {$name} dépasse l’échelle autorisée.");
            }
        }
    }

    /**
     * @param  list<mixed>  $questions
     */
    private function validateAddedQuestions(array $questions): void
    {
        foreach ($questions as $question) {
            if (! is_array($question)) {
                $this->invalid('Chaque question ajoutée doit être un objet SurveyJS.');
            }
            $name = $question['name'] ?? null;
            $type = $question['type'] ?? null;
            if (! is_string($name) || $name === '' || ! is_string($type) || $type === '') {
                $this->invalid('Chaque question ajoutée doit avoir un nom et un type valides.');
            }
            if (! in_array($type, self::SUPPORTED_TYPES, true)) {
                $this->invalid("Type de question SurveyJS non pris en charge : {$type}.");
            }
            $this->validateChoices($question, $name, $type, true);
            $this->validateBooleanAndRatingAnswers($question, $name, $type, true);
        }
    }

    /**
     * @param  array<string, mixed>  $element
     * @param  array<string, true>  $titles
     */
    private function validateUniqueTitle(array $element, array &$titles, string $name): void
    {
        $title = $this->localizedText($element['title'] ?? '');
        if ($title === '') {
            return;
        }

        $normalized = preg_replace('/\s+/u', ' ', mb_strtolower(trim($title)));
        if (! is_string($normalized) || $normalized === '') {
            return;
        }
        if (isset($titles[$normalized])) {
            $this->invalid("Plusieurs questions ont le même intitulé : {$name}.");
        }
        $titles[$normalized] = true;
    }

    private function localizedText(mixed $value): string
    {
        if (is_string($value)) {
            return trim($value);
        }
        if (! is_array($value)) {
            return '';
        }

        foreach ($value as $text) {
            if (is_string($text) && trim($text) !== '') {
                return trim($text);
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function isEmptyOrPlaceholderDraft(array $data): bool
    {
        $elements = $data['elements'] ?? [];
        foreach ((array) ($data['pages'] ?? []) as $page) {
            if (is_array($page)) {
                $elements = array_merge(
                    is_array($elements) ? $elements : [],
                    is_array($page['elements'] ?? null) ? $page['elements'] : [],
                );
            }
        }
        if ($elements === []) {
            return true;
        }

        return count($elements) === 1
            && is_array($elements[0])
            && ($elements[0]['name'] ?? null) === 'question1'
            && ($elements[0]['type'] ?? null) === 'text'
            && in_array($elements[0]['title'] ?? null, ['Votre question', 'Your question'], true);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  callable(array<string, mixed>&): void  $callback
     */
    private function walkElements(array &$data, callable $callback): void
    {
        $walk = function (array &$elements) use (&$walk, $callback): void {
            foreach ($elements as &$element) {
                if (! is_array($element)) {
                    continue;
                }
                $callback($element);
                if (is_array($element['elements'] ?? null)) {
                    $walk($element['elements']);
                }
            }
            unset($element);
        };

        if (is_array($data['elements'] ?? null)) {
            $walk($data['elements']);
        }
        if (is_array($data['pages'] ?? null)) {
            foreach ($data['pages'] as &$page) {
                if (is_array($page['elements'] ?? null)) {
                    $walk($page['elements']);
                }
            }
            unset($page);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $names
     */
    private function removeElements(array &$data, array $names, int &$deleted): void
    {
        $wanted = array_flip($names);
        $remove = function (array &$elements) use (&$remove, $wanted, &$deleted): void {
            foreach ($elements as $index => &$element) {
                if (! is_array($element)) {
                    continue;
                }
                if (isset($wanted[$element['name'] ?? ''])) {
                    unset($elements[$index]);
                    $deleted++;

                    continue;
                }
                if (is_array($element['elements'] ?? null)) {
                    $remove($element['elements']);
                }
            }
            $elements = array_values($elements);
        };

        if (is_array($data['elements'] ?? null)) {
            $remove($data['elements']);
        }
        if (is_array($data['pages'] ?? null)) {
            foreach ($data['pages'] as &$page) {
                if (is_array($page['elements'] ?? null)) {
                    $remove($page['elements']);
                }
            }
            unset($page);
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['operation' => $message]);
    }
}
