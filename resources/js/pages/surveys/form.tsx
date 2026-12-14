import 'survey-core/i18n/english';
import 'survey-creator-core/i18n/english';

import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Check,
    Maximize2,
    Minimize2,
    SlidersHorizontal,
    Bot,
    Send,
    RotateCcw,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { SurveyCreator, SurveyCreatorComponent } from 'survey-creator-react';
import { toast } from 'sonner';
import Heading from '@/components/heading';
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
    const [isFullscreen, setIsFullscreen] = useState(false);
    const [effectiveSurveyId, setEffectiveSurveyId] = useState(survey?.id);
    const [chatInput, setChatInput] = useState('');
    const [chatMessages, setChatMessages] = useState<{ role: 'user' | 'assistant'; content: string }[]>([]);
    const [versions, setVersions] = useState<{ version: number; created_at: string }[]>([]);
    const [chatLoading, setChatLoading] = useState(false);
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

 
    const apiRequest = async (url: string, body?: Record<string, unknown>) => {
        const xsrfCookie = document.cookie
            .split('; ')
            .find((item) => item.startsWith('XSRF-TOKEN='))
            ?.split('=')
            .slice(1)
            .join('=');

        const response = await fetch(url, {
            method: body ? 'POST' : 'GET',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(xsrfCookie ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrfCookie) } : {}),
            },
            ...(body ? { body: JSON.stringify(body) } : {}),
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message ?? 'Une erreur est survenue.');
        return data;
    };

    const loadAiHistory = async (id: string) => {
        try {
            const data = await apiRequest(`/surveys/${id}/ai/messages`);
            setChatMessages(data.messages ?? []);
            setVersions(data.versions ?? []);
        } catch {
            toast.error("Impossible de charger l'historique IA.");
        }
    };

    useEffect(() => {
        if (effectiveSurveyId) void loadAiHistory(effectiveSurveyId);
    }, [effectiveSurveyId]);

    const sendAiMessage = async (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const message = chatInput.trim();
        if (!message || chatLoading) return;

        setChatInput('');
        setChatMessages((current) => [...current, { role: 'user', content: message }]);
        setChatLoading(true);

        try {
            const data = await apiRequest('/surveys/ai', {
                survey_id: effectiveSurveyId,
                message,
                access_mode: accessMode,
                single_use: singleUse,
            });

            setEffectiveSurveyId(data.survey_id);
            creator.JSON = data.survey;
            setChatMessages((current) => [...current, { role: 'assistant', content: data.message }]);
            if (data.version) {
                setVersions((current) => [{ version: data.version, created_at: new Date().toISOString() }, ...current]);
            }
            toast.success('Survey mis à jour par IA.');
        } catch (error) {
            toast.error(error instanceof Error ? error.message : "Impossible de traiter la demande IA.");
            setChatMessages((current) => current.slice(0, -1));
            setChatInput(message);
        } finally {
            setChatLoading(false);
        }
    };

    const restoreVersion = async (version: number) => {
        if (!effectiveSurveyId || chatLoading) return;
        setChatLoading(true);
        try {
            const data = await apiRequest(`/surveys/${effectiveSurveyId}/ai/versions/${version}/restore`, {});
            creator.JSON = data.survey;
            await loadAiHistory(effectiveSurveyId);
            toast.success(`Version ${version} restaurée.`);
        } catch {
            toast.error("Impossible de restaurer cette version.");
        } finally {
            setChatLoading(false);
        }
    };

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
        };
        const options = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (nextErrors: Record<string, string>) =>
                setErrors(nextErrors),
        };

        if (effectiveSurveyId) {
            router.put(`/surveys/${effectiveSurveyId}`, payload, options);
        } else {
            router.post('/surveys', payload, options);
        }
    };

    return (
        <>
            <Head title={effectiveSurveyId ? 'Modifier le survey' : 'Nouveau survey'} />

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
                                effectiveSurveyId ? 'Modifier le survey' : 'Nouveau survey'
                            }
                            description="Composez le questionnaire, personnalisez son thème et configurez sa logique avec SurveyJS."
                        />
                    </div>
                    <Button disabled={processing}>
                        <Check />
                        {effectiveSurveyId ? 'Enregistrer' : 'Créer le survey'}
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

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Bot className="size-5" />
                            Assistant IA — création du questionnaire
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="max-h-72 space-y-3 overflow-y-auto rounded-lg border p-3">
                            {chatMessages.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    Décrivez le questionnaire souhaité ou demandez une modification. L’IA mettra à jour directement le Designer SurveyJS.
                                </p>
                            )}
                            {chatMessages.map((item, index) => (
                                <div key={index} className={`max-w-[90%] rounded-lg p-3 text-sm ${item.role === 'user' ? 'ml-auto bg-primary text-primary-foreground' : 'bg-muted'}`}>
                                    <p className="mb-1 text-xs font-semibold opacity-70">{item.role === 'user' ? 'Vous' : 'Assistant IA'}</p>
                                    <p className="whitespace-pre-wrap">{item.content}</p>
                                </div>
                            ))}
                            {chatLoading && <p className="text-sm text-muted-foreground">L’assistant réfléchit…</p>}
                        </div>
                        <form onSubmit={sendAiMessage} className="flex gap-2">
                            <textarea
                                value={chatInput}
                                onChange={(event) => setChatInput(event.target.value)}
                                placeholder="Ex. Crée un questionnaire de satisfaction avec 10 questions…"
                                rows={2}
                                maxLength={10000}
                                className="min-h-12 flex-1 resize-y rounded-md border bg-background px-3 py-2 text-sm"
                                disabled={chatLoading}
                            />
                            <Button type="submit" disabled={chatLoading || !chatInput.trim()}>
                                <Send className="size-4" />
                                Envoyer
                            </Button>
                        </form>
                        {versions.length > 0 && (
                            <div className="flex flex-wrap items-center gap-2 border-t pt-3">
                                <span className="text-sm font-medium">Versions :</span>
                                {versions.slice(0, 5).map((item) => (
                                    <Button key={item.version} type="button" size="sm" variant="outline" disabled={chatLoading} onClick={() => restoreVersion(item.version)}>
                                        <RotateCcw className="mr-1 size-3" />
                                        V{item.version}
                                    </Button>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>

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
                </div>

                <div className="flex flex-wrap justify-end gap-2 border-t pt-4">
                    <Button variant="outline" type="button" asChild>
                        <Link href="/surveys">Annuler</Link>
                    </Button>
                    <Button disabled={processing}>
                        <Check />
                        {effectiveSurveyId ? 'Enregistrer' : 'Créer le survey'}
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
