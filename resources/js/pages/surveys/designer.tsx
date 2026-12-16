import 'survey-core/i18n/english';
import 'survey-creator-core/i18n/english';

import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, Maximize2, Minimize2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { SurveyCreator, SurveyCreatorComponent } from 'survey-creator-react';
import { toast } from 'sonner';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import type { Survey, SurveyData } from '@/types';

export default function SurveyDesigner({ survey }: { survey: Survey }) {
    const designerRef = useRef<HTMLDivElement>(null);
    const [isFullscreen, setIsFullscreen] = useState(false);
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
        model.JSON = survey.data;

        return model;
    });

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
        };
        const options = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (nextErrors: Record<string, string>) =>
                setErrors(nextErrors),
        };

        router.put(`/surveys/${survey.id}`, payload, options);
    };

    return (
        <>
            <Head title="Designer du survey" />

            <form className="space-y-6 p-4" onSubmit={submit}>
                <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div className="flex items-start gap-3">
                        <Button variant="outline" size="icon" asChild>
                            <Link
                                href={`/surveys/${survey.id}`}
                                aria-label="Retour"
                            >
                                <ArrowLeft />
                            </Link>
                        </Button>
                        <Heading
                            title="Designer du survey"
                            description="Composez le questionnaire, personnalisez son thème et configurez sa logique avec SurveyJS."
                        />
                    </div>
                    <Button disabled={processing}>
                        <Check />
                        Enregistrer
                    </Button>
                </div>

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
                </div>

                <div className="flex flex-wrap justify-end gap-2 border-t pt-4">
                    <Button variant="outline" type="button" asChild>
                        <Link href={`/surveys/${survey.id}`}>Annuler</Link>
                    </Button>
                    <Button disabled={processing}>
                        <Check />
                        Enregistrer
                    </Button>
                </div>
            </form>
        </>
    );
}

SurveyDesigner.layout = {
    breadcrumbs: [
        { title: 'Surveys', href: '/surveys' },
        { title: 'Éditeur SurveyJS', href: '#' },
    ],
};
