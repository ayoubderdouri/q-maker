import { Head, useForm } from '@inertiajs/react';
import { LockKeyhole } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Props = {
    survey: {
        id: string;
        title: string;
    };
};

export default function SurveyAccess({ survey }: Props) {
    const form = useForm({ access_code: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`/s/${survey.id}/access`);
    };

    return (
        <div className="flex min-h-screen items-center justify-center bg-muted/30 p-4">
            <Head title={`Accès à ${survey.title}`} />
            <Card className="w-full max-w-md">
                <CardHeader className="text-center">
                    <div className="mx-auto mb-2 flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary">
                        <LockKeyhole />
                    </div>
                    <CardTitle>{survey.title}</CardTitle>
                    <CardDescription>
                        Saisissez le code d’accès communiqué par le créateur du
                        survey.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form onSubmit={submit} className="space-y-5">
                        <div className="grid gap-2">
                            <Label htmlFor="access_code">Code d’accès</Label>
                            <Input
                                id="access_code"
                                value={form.data.access_code}
                                onChange={(event) =>
                                    form.setData(
                                        'access_code',
                                        event.target.value.toUpperCase(),
                                    )
                                }
                                autoComplete="off"
                                autoFocus
                                required
                                className="text-center font-mono text-lg tracking-widest"
                            />
                            <InputError message={form.errors.access_code} />
                        </div>
                        <Button className="w-full" disabled={form.processing}>
                            Accéder au survey
                        </Button>
                    </form>
                </CardContent>
            </Card>
        </div>
    );
}
