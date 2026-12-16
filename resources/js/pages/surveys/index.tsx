import { Head, Link, router } from '@inertiajs/react';
import {
    ClipboardList,
    Eye,
    FilePlus2,
    Palette,
    Pencil,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';

import Heading from '@/components/heading';
import {
    surveyDescription,
    surveyQuestionCount,
    surveyTitle,
} from '@/lib/survey';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

import type { Survey } from '@/types';

export default function SurveysIndex({ surveys }: { surveys: Survey[] }) {
    const [surveyToDelete, setSurveyToDelete] = useState<Survey | null>(null);

    const deleteSurvey = () => {
        if (!surveyToDelete) return;

        router.delete(`/surveys/${surveyToDelete.id}`, {
            preserveScroll: true,
            onFinish: () => setSurveyToDelete(null),
        });
    };

    return (
        <>
            <Head title="Surveys" />

            <div className="space-y-6 p-4">
                {/* Header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <Heading
                        title="Surveys"
                        description="Créez des questionnaires structurés et gérez leurs paramètres."
                    />

                    <Button asChild>
                        <Link href="/surveys/create">
                            <FilePlus2 />
                            Nouveau survey
                        </Link>
                    </Button>
                </div>

                {/* Empty State */}
                {surveys.length === 0 ? (
                    <Card className="items-center border-dashed py-14 text-center">
                        <CardContent className="flex flex-col items-center gap-4">
                            <div className="rounded-full bg-muted p-4">
                                <ClipboardList className="size-8 text-muted-foreground" />
                            </div>

                            <div className="space-y-1">
                                <h2 className="text-lg font-semibold">
                                    Aucun survey pour le moment
                                </h2>

                                <p className="max-w-md text-sm text-muted-foreground">
                                    Commencez par un questionnaire avec une ou
                                    plusieurs questions.
                                </p>
                            </div>

                            <Button asChild>
                                <Link href="/surveys/create">
                                    <FilePlus2 />
                                    Créer un survey
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>
                ) : (
                    /* Surveys Grid */
                    <div className="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                        {surveys.map((survey) => {
                            const questionCount = surveyQuestionCount(
                                survey.data,
                            );
                            const title = surveyTitle(survey.data);

                            return (
                                <Card
                                    key={survey.id}
                                    className="justify-between transition-shadow hover:shadow-md"
                                >
                                    <CardHeader>
                                        <div className="flex items-start justify-between gap-3">
                                            <CardTitle className="line-clamp-2 text-lg">
                                                {title}
                                            </CardTitle>

                                            <Badge variant="secondary">
                                                {questionCount}{' '}
                                                {questionCount > 1
                                                    ? 'questions'
                                                    : 'question'}
                                            </Badge>
                                        </div>

                                        <CardDescription className="line-clamp-2 min-h-10">
                                            {surveyDescription(survey.data) ||
                                                'Aucune description'}
                                        </CardDescription>
                                    </CardHeader>

                                    <CardContent className="flex items-center justify-between gap-2">
                                        {/* Access Status */}
                                        <Badge
                                            variant={
                                                survey.access_mode ===
                                                'protected'
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                        >
                                            {survey.access_mode === 'protected'
                                                ? 'Protégé'
                                                : 'Public'}
                                        </Badge>
                                        <Badge variant="secondary">
                                            {survey.is_published
                                                ? 'Publié'
                                                : 'Brouillon'}
                                        </Badge>

                                        {/* Actions */}
                                        <div className="flex items-center gap-1">
                                            {/* View */}
                                            <Button
                                                variant="outline"
                                                size="icon"
                                                asChild
                                            >
                                                <Link
                                                    href={`/surveys/${survey.id}`}
                                                    aria-label={`Consulter ${title}`}
                                                    title="Consulter"
                                                >
                                                    <Eye />
                                                </Link>
                                            </Button>

                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                asChild
                                            >
                                                <Link
                                                    href={`/surveys/${survey.id}/designer`}
                                                    aria-label={`Ouvrir ${title} dans le Designer`}
                                                    title="Ouvrir le Designer"
                                                >
                                                    <Palette />
                                                </Link>
                                            </Button>

                                            {/* Edit */}
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                asChild
                                            >
                                                <Link
                                                    href={`/surveys/${survey.id}/edit`}
                                                    aria-label={`Modifier ${title}`}
                                                    title="Modifier"
                                                >
                                                    <Pencil />
                                                </Link>
                                            </Button>

                                            {/* Delete */}
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                onClick={() =>
                                                    setSurveyToDelete(survey)
                                                }
                                                aria-label={`Supprimer ${title}`}
                                                title="Supprimer"
                                            >
                                                <Trash2 className="text-destructive" />
                                            </Button>
                                        </div>
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </div>
                )}
            </div>

            {/* Delete Confirmation */}
            <Dialog
                open={surveyToDelete !== null}
                onOpenChange={(open) => !open && setSurveyToDelete(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Supprimer ce survey ?</DialogTitle>

                        <DialogDescription>
                            «{' '}
                            {surveyToDelete
                                ? surveyTitle(surveyToDelete.data)
                                : ''}{' '}
                            » sera supprimé définitivement. Cette action est
                            irréversible.
                        </DialogDescription>
                    </DialogHeader>

                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setSurveyToDelete(null)}
                        >
                            Annuler
                        </Button>

                        <Button variant="destructive" onClick={deleteSurvey}>
                            <Trash2 />
                            Supprimer
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

SurveysIndex.layout = {
    breadcrumbs: [
        {
            title: 'Surveys',
            href: '/surveys',
        },
    ],
};
