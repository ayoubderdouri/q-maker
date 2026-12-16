import { useForm } from '@inertiajs/react';
import { Check, LoaderCircle, SlidersHorizontal } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { Survey } from '@/types';

export default function AccessSettings({ survey }: { survey: Survey }) {
    const form = useForm({
        access_mode: survey.access_mode,
        single_use: survey.single_use,
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.patch(`/surveys/${survey.id}/access-settings`, {
            preserveScroll: true,
        });
    };

    return (
        <Card className="gap-4 py-4">
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <SlidersHorizontal className="size-5" />
                    Paramètres d’accès et de partage
                </CardTitle>
            </CardHeader>
            <CardContent>
                <form onSubmit={submit} className="space-y-3">
                    <fieldset
                        disabled={form.processing}
                        className="grid gap-3 sm:grid-cols-2"
                    >
                        <legend className="sr-only">Mode d’accès</legend>
                        <label
                            className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3 ${form.data.access_mode === 'public' ? 'border-primary bg-primary/5' : ''}`}
                        >
                            <input
                                type="radio"
                                name="access_mode"
                                value="public"
                                checked={form.data.access_mode === 'public'}
                                onChange={() =>
                                    form.setData('access_mode', 'public')
                                }
                                className="mt-1"
                            />
                            <span>
                                <span className="block font-medium">
                                    Survey public
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    Toute personne disposant du lien peut
                                    participer, sans code.
                                </span>
                            </span>
                        </label>
                        <label
                            className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3 ${form.data.access_mode === 'protected' ? 'border-primary bg-primary/5' : ''}`}
                        >
                            <input
                                type="radio"
                                name="access_mode"
                                value="protected"
                                checked={form.data.access_mode === 'protected'}
                                onChange={() =>
                                    form.setData('access_mode', 'protected')
                                }
                                className="mt-1"
                            />
                            <span>
                                <span className="block font-medium">
                                    Survey protégé
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    Seuls les participants ajoutés disposant de
                                    leur code peuvent participer.
                                </span>
                            </span>
                        </label>
                    </fieldset>
                    <InputError message={form.errors.access_mode} />
                    <label className="flex items-start gap-3 rounded-lg border p-3">
                        <input
                            type="checkbox"
                            disabled={form.processing}
                            checked={form.data.single_use}
                            onChange={(event) =>
                                form.setData('single_use', event.target.checked)
                            }
                            className="mt-1"
                        />
                        <span className="grid gap-1">
                            <span className="font-medium">
                                Limiter à une soumission
                            </span>
                            <span className="text-sm text-muted-foreground">
                                {form.data.access_mode === 'protected'
                                    ? 'Chaque participant peut utiliser son code une seule fois.'
                                    : 'Une seule réponse est autorisée par session de navigateur.'}
                            </span>
                        </span>
                    </label>
                    <InputError message={form.errors.single_use} />
                    <div className="flex justify-end">
                        <Button
                            type="submit"
                            disabled={form.processing || !form.isDirty}
                        >
                            {form.processing ? (
                                <LoaderCircle className="animate-spin" />
                            ) : (
                                <Check />
                            )}
                            {form.processing
                                ? 'Enregistrement...'
                                : 'Enregistrer les paramètres'}
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}
