import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { SurveyData } from '@/types';

export default function SurveyForm() {
    const [title, setTitle] = useState('');
    const [description, setDescription] = useState('');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data: SurveyData = {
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

        router.post(
            '/surveys',
            { data, access_mode: 'public', single_use: false },
            options,
        );
    };

    return (
        <>
            <Head title="Nouveau survey" />
            <form className="space-y-6 p-4" onSubmit={submit}>
                <div className="flex items-start gap-3">
                    <Button variant="outline" size="icon" asChild>
                        <Link href="/surveys" aria-label="Retour">
                            <ArrowLeft />
                        </Link>
                    </Button>
                    <Heading
                        title="Nouveau survey"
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
                        <Link href="/surveys">Annuler</Link>
                    </Button>
                    <Button disabled={processing}>
                        <Check />
                        Créer le survey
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
