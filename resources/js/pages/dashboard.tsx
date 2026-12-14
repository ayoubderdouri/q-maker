import { Head, Link } from '@inertiajs/react';
import { ArrowRight, ListChecks, Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { dashboard } from '@/routes';

export default function Dashboard() {
    return (
        <>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <div className="max-w-xl space-y-2 py-6">
                    <p className="text-sm font-medium text-muted-foreground">
                        Q-Maker
                    </p>
                    <h1 className="text-3xl font-semibold tracking-tight">
                        Créez des surveys qui vont à l’essentiel
                    </h1>
                    <p className="leading-6 text-muted-foreground">
                        Gérez vos questionnaires, organisez les questions et
                        contrôlez les modalités d’accès depuis un seul espace.
                    </p>
                </div>
                <div className="grid gap-4 md:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <div className="mb-2 w-fit rounded-lg bg-muted p-2">
                                <ListChecks />
                            </div>
                            <CardTitle>Mes surveys</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-sm text-muted-foreground">
                                Consultez, modifiez et organisez vos
                                questionnaires existants.
                            </p>
                            <Button variant="outline" asChild>
                                <Link href="/surveys">
                                    Ouvrir la liste
                                    <ArrowRight />
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>
                    <Card className="bg-primary text-primary-foreground">
                        <CardHeader>
                            <div className="mb-2 w-fit rounded-lg bg-primary-foreground/10 p-2">
                                <Plus />
                            </div>
                            <CardTitle>Nouveau questionnaire</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-sm text-primary-foreground/75">
                                Lancez un survey avec plusieurs types de
                                questions et un aperçu immédiat.
                            </p>
                            <Button variant="secondary" asChild>
                                <Link href="/surveys/create">
                                    Créer un survey
                                    <ArrowRight />
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
