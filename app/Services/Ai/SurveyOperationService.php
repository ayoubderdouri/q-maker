<?php

namespace App\Services\Ai;

use Illuminate\Validation\ValidationException;

class SurveyOperationService
{
    /**
     * @param  array<string, mixed>  $draft
     * @param  list<array<string, mixed>>  $operations
     * @return array<string, mixed>
     */
    public function apply(array $draft, array $operations): array
    {
        foreach ($operations as $operation) {
            $type = $operation['type'] ?? null;
            if (! is_string($type)) {
                $this->invalid('Chaque opération doit avoir un type.');
            }

            $draft = match ($type) {
                'create_survey', 'replace_survey' => $this->replaceSurvey($operation),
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
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function replaceSurvey(array $operation): array
    {
        $data = $operation['survey'] ?? null;
        if (! is_array($data)) {
            $this->invalid('La création du survey nécessite un objet survey.');
        }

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

        $targetPage = $operation['page'] ?? null;
        if (! is_array($draft['pages'] ?? null) || $draft['pages'] === []) {
            $draft['pages'] = [['name' => 'page1', 'elements' => []]];
        }

        $pageIndex = 0;
        if (is_string($targetPage)) {
            foreach ($draft['pages'] as $index => $page) {
                if (($page['name'] ?? null) === $targetPage) {
                    $pageIndex = $index;
                    break;
                }
            }
        }

        if (! isset($draft['pages'][$pageIndex]['elements']) || ! is_array($draft['pages'][$pageIndex]['elements'])) {
            $draft['pages'][$pageIndex]['elements'] = [];
        }

        array_push($draft['pages'][$pageIndex]['elements'], ...array_values($questions));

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
            if ($element['name'] === $name) {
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

        return $this->updateQuestion($draft, [
            'question' => $name,
            'patch' => ['choices' => array_values($choices)],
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
    private function validateSurvey(array $data): void
    {
        $names = [];
        $count = 0;
        $walk = function (mixed $elements) use (&$walk, &$names, &$count): void {
            if (! is_array($elements)) {
                return;
            }

            foreach ($elements as $element) {
                if (! is_array($element)) {
                    $this->invalid('Un élément SurveyJS est invalide.');
                }

                $hasQuestionShape = is_string($element['name'] ?? null) && is_string($element['type'] ?? null);
                if ($hasQuestionShape) {
                    $name = $element['name'];
                    if ($name === '' || isset($names[$name])) {
                        $this->invalid("Nom de question vide ou dupliqué : {$name}.");
                    }
                    $names[$name] = true;
                    $count++;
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
