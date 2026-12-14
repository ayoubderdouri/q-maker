import 'survey-core/i18n/english';
import 'survey-creator-core/i18n/english';

import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Check,
    Maximize2,
    Minimize2,
    SlidersHorizontal,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { SurveyCreator, SurveyCreatorComponent } from 'survey-creator-react';
import { toast } from 'sonner';
import Heading from '@/components/heading';
import AiChatPanel from '@/components/ai-chat-panel';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import type { Survey, SurveyData } from '@/types';

const defaultSurvey: SurveyData = {
    title: 'Nouveau survey',
    description: '',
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

export default function SurveyForm({ survey }: { survey?: Survey }) {
    const designerRef = useRef<HTMLDivElement>(null);
    const clientDraftRevisionRef = useRef(0);
    const applyingAiDraftRef = useRef(false);
    const [isFullscreen, setIsFullscreen] = useState(false);
    const [, setClientDraftRevision] = useState(0);
    const [aiConversationId, setAiConversationId] = useState<string | null>(
        null,
    );
    const [creator] = useState(() => {
        const model = new SurveyCreator({
            showJSONEditorTab: true,
            showLogicTab: true,
            showTranslationTab: true,
            showThemeTab: true,
            showSaveButton: false,
            autoSaveEnabled: false,
        });

        model.locale = 'fr';
        model.JSON = survey?.data ?? defaultSurvey;
        model.onModified.add(() => {
            if (!applyingAiDraftRef.current) {
                clientDraftRevisionRef.current += 1;
                setClientDraftRevision(clientDraftRevisionRef.current);
            }
        });

        return model;
    });

    const [accessMode, setAccessMode] = useState<'public' | 'protected'>(
        survey?.access_mode ?? 'public',
    );
    const [singleUse, setSingleUse] = useState(survey?.single_use ?? false);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    useEffect(() => {
        const syncFullscreenState = () => {
            setIsFullscreen(document.fullscreenElement === designerRef.current);
        };

        document.addEventListener('fullscreenchange', syncFullscreenState);

        return () => {
            document.removeEventListener(
                'fullscreenchange',
                syncFullscreenState,
            );
        };
    }, []);

    const toggleFullscreen = async () => {
        try {
            if (document.fullscreenElement) {
                await document.exitFullscreen();
            } else {
                await designerRef.current?.requestFullscreen({
                    navigationUI: 'hide',
                });
            }
        } catch {
            toast.error("Le mode plein écran n'est pas disponible.");
        }
    };

    const submit = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const payload = {
            data: creator.JSON as SurveyData,
            access_mode: accessMode,
            single_use: singleUse,
            ai_conversation_id: aiConversationId,
        };
        const options = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (nextErrors: Record<string, string>) =>
                setErrors(nextErrors),
        };

        if (survey) {
            router.put(`/surveys/${survey.id}`, payload, options);
        } else {
            router.post('/surveys', payload, options);
        }
    };

    return (
        <>
            <Head title={survey ? 'Modifier le survey' : 'Nouveau survey'} />

            <form className="space-y-6 p-4" onSubmit={submit}>
                <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div className="flex items-start gap-3">
                        <Button variant="outline" size="icon" asChild>
                            <Link
                                href={
                                    survey
                                        ? `/surveys/${survey.id}`
                                        : '/surveys'
                                }
                                aria-label="Retour"
                            >
                                <ArrowLeft />
                            </Link>
                        </Button>
                        <Heading
                            title={
                                survey ? 'Modifier le survey' : 'Nouveau survey'
                            }
                            description="Composez le questionnaire, personnalisez son thème et configurez sa logique avec SurveyJS."
                        />
                    </div>
                    <Button disabled={processing}>
                        <Check />
                        {survey ? 'Enregistrer' : 'Créer le survey'}
                    </Button>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <SlidersHorizontal className="size-5" />
                            Paramètres d’accès et de partage
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <label
                                className={`flex cursor-pointer items-start gap-3 rounded-lg border p-4 ${
                                    accessMode === 'public'
                                        ? 'border-primary bg-primary/5'
                                        : ''
                                }`}
                            >
                                <input
                                    type="radio"
                                    name="access_mode"
                                    value="public"
                                    checked={accessMode === 'public'}
                                    onChange={() => setAccessMode('public')}
                                    className="mt-1"
                                />
                                <span>
                                    <span className="block font-medium">
                                        Survey public
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        Toute personne disposant du lien peut
                                        participer.
                                    </span>
                                </span>
                            </label>
                            <label
                                className={`flex cursor-pointer items-start gap-3 rounded-lg border p-4 ${
                                    accessMode === 'protected'
                                        ? 'border-primary bg-primary/5'
                                        : ''
                                }`}
                            >
                                <input
                                    type="radio"
                                    name="access_mode"
                                    value="protected"
                                    checked={accessMode === 'protected'}
                                    onChange={() => setAccessMode('protected')}
                                    className="mt-1"
                                />
                                <span>
                                    <span className="block font-medium">
                                        Survey protégé
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        Seuls les participants disposant de leur
                                        code peuvent participer.
                                    </span>
                                </span>
                            </label>
                        </div>
                        <InputError message={errors.access_mode} />
                        <label className="flex items-start gap-3 rounded-lg border p-4">
                            <input
                                type="checkbox"
                                checked={singleUse}
                                onChange={(event) =>
                                    setSingleUse(event.target.checked)
                                }
                                className="mt-1"
                            />
                            <div className="grid gap-1">
                                <Label>Limiter à une soumission</Label>
                                <p className="text-sm text-muted-foreground">
                                    {accessMode === 'protected'
                                        ? 'Chaque participant peut utiliser son code une seule fois.'
                                        : 'Une seule réponse est autorisée par session de navigateur.'}
                                </p>
                            </div>
                        </label>
                        <InputError message={errors.single_use} />
                    </CardContent>
                </Card>

                <InputError message={errors.data} />

                <div
                    ref={designerRef}
                    className="relative overflow-hidden rounded-xl border bg-background [&:fullscreen]:h-screen [&:fullscreen]:w-screen [&:fullscreen]:rounded-none [&:fullscreen]:border-0 [&:fullscreen>div]:h-full"
                >
                    <Button
                        type="button"
                        variant="secondary"
                        size="icon"
                        className="absolute bottom-4 left-1/2 z-[100] -translate-x-1/2 rounded-full shadow-lg"
                        onClick={toggleFullscreen}
                        aria-label={
                            isFullscreen
                                ? 'Quitter le plein écran'
                                : 'Ouvrir le Designer en plein écran'
                        }
                        title={
                            isFullscreen
                                ? 'Quitter le plein écran'
                                : 'Ouvrir le Designer en plein écran'
                        }
                    >
                        {isFullscreen ? <Minimize2 /> : <Maximize2 />}
                    </Button>
                    <SurveyCreatorComponent creator={creator} />
                    <AiChatPanel
                        visible={isFullscreen}
                        surveyId={survey?.id}
                        conversationId={aiConversationId}
                        onConversationChange={setAiConversationId}
                        getDraft={() => creator.JSON as SurveyData}
                        getDraftRevision={() => clientDraftRevisionRef.current}
                        applyDraft={(draft) => {
                            applyingAiDraftRef.current = true;
                            creator.JSON = draft;
                            queueMicrotask(() => {
                                applyingAiDraftRef.current = false;
                            });
                        }}
                    />
                </div>

                <div className="flex flex-wrap justify-end gap-2 border-t pt-4">
                    <Button variant="outline" type="button" asChild>
                        <Link href="/surveys">Annuler</Link>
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
        { title: 'Éditeur SurveyJS', href: '#' },
    ],
};
