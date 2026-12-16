import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { LocalizedText, Survey, SurveyData } from '@/types';

function editableText(value: LocalizedText | undefined): string {
    if (typeof value === 'string') return value;
    return value?.fr ?? value?.default ?? Object.values(value ?? {})[0] ?? '';
}

function updateText(
    value: LocalizedText | undefined,
    text: string,
): LocalizedText {
    if (!value || typeof value === 'string') return text;
    const key =
        'fr' in value
            ? 'fr'
            : 'default' in value
              ? 'default'
              : (Object.keys(value)[0] ?? 'default');
    return { ...value, [key]: text };
}

export default function SurveyForm({ survey }: { survey?: Survey }) {
    const [title, setTitle] = useState(editableText(survey?.data.title));
    const [description, setDescription] = useState(
        editableText(survey?.data.description),
    );
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data: SurveyData = survey
            ? {
                  ...survey.data,
                  ...(title !== editableText(survey.data.title) && {
                      title: updateText(survey.data.title, title),
                  }),
                  ...(description !== editableText(survey.data.description) && {
                      description: updateText(
                          survey.data.description,
                          description,
                      ),
                  }),
              }
            : {
                  title,
                  description,
                  pages: [
                      {
                          name: 'page1',
                          elements: [
                              {
                                  type: 'text',
                                  name: 'question1',
                                  title: 'Votre question',
                              },
                          ],
                      },
                  ],
              };
        const options = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (nextErrors: Record<string, string>) =>
                setErrors(nextErrors),
        };

        if (survey) {
            router.put(`/surveys/${survey.id}`, { data }, options);
        } else {
            router.post(
                '/surveys',
                { data, access_mode: 'public', single_use: false },
                options,
            );
        }
    };

    return (
        <>
            <Head title={survey ? 'Modifier le survey' : 'Nouveau survey'} />
            <form className="space-y-6 p-4" onSubmit={submit}>
                <div className="flex items-start gap-3">
                    <Button variant="outline" size="icon" asChild>
                        <Link
                            href={survey ? `/surveys/${survey.id}` : '/surveys'}
                            aria-label="Retour"
                        >
                            <ArrowLeft />
                        </Link>
                    </Button>
                    <Heading
                        title={survey ? 'Modifier le survey' : 'Nouveau survey'}
                        description="Renseignez le titre et la description du questionnaire."
                    />
                </div>
                <Card>
                    <CardContent className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="title">Titre</Label>
                            <Input
                                id="title"
                                value={title}
                                onChange={(event) =>
                                    setTitle(event.target.value)
                                }
                            />
                            <InputError message={errors['data.title']} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="description">Description</Label>
                            <textarea
                                id="description"
                                value={description}
                                onChange={(event) =>
                                    setDescription(event.target.value)
                                }
                                rows={4}
                                className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            />
                            <InputError message={errors['data.description']} />
                        </div>
                        <InputError message={errors.data} />
                        <InputError message={errors.access_mode} />
                        <InputError message={errors.single_use} />
                    </CardContent>
                </Card>
                <div className="flex justify-end gap-2">
                    <Button variant="outline" type="button" asChild>
                        <Link
                            href={survey ? `/surveys/${survey.id}` : '/surveys'}
                        >
                            Annuler
                        </Link>
                    </Button>
                    <Button disabled={processing}>
                        <Check />
                        {survey ? 'Enregistrer' : 'Créer le survey'}
                    </Button>
                </div>
            </form>
        </>
    );
}

SurveyForm.layout = {
    breadcrumbs: [
        { title: 'Surveys', href: '/surveys' },
        { title: 'Informations', href: '#' },
    ],
};
