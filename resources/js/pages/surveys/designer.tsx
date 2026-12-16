import "survey-core/i18n/english";
import "survey-creator-core/i18n/english";

import * as DialogPrimitive from "@radix-ui/react-dialog";
import { Head, Link, router } from "@inertiajs/react";
import { Action } from "survey-core";
import { ArrowLeft, Check, X } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import type { TabJsonEditorBasePlugin } from "survey-creator-core";
import { SurveyCreator, SurveyCreatorComponent } from "survey-creator-react";
import { toast } from "sonner";

import Heading from "@/components/heading";
import InputError from "@/components/input-error";
import { Button } from "@/components/ui/button";
import {
    Dialog,
    DialogHeader,
    DialogOverlay,
    DialogPortal,
    DialogTitle,
} from "@/components/ui/dialog";
import { surveyTheme } from "@/lib/survey";
import type { Survey } from "@/types";

export default function SurveyDesigner({ survey }: { survey: Survey }) {
    const designerRef = useRef<HTMLDivElement>(null);

    const [isFullscreen, setIsFullscreen] = useState(false);
    const [autoSave, setAutoSave] = useState(true);
    const [chatOpen, setChatOpen] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const [saveStatus, setSaveStatus] = useState(
        "Enregistrement automatique activé",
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

        model.locale = "fr";
        model.JSON = survey.data;

        const theme = surveyTheme(survey.data);
        if (theme) model.theme = theme;

        return model;
    });

    const snapshot = () =>
        JSON.stringify({
            ...creator.JSON,
            theme: creator.theme,
        });

    const hasUnappliedJson = () =>
        creator.getPlugin<TabJsonEditorBasePlugin>("json")?.model
            ?.isJSONChanged ?? false;

    const savedSnapshot = useRef(snapshot());
    const saveQueue = useRef<Promise<void>>(Promise.resolve());

    const queuedSave = useRef<{
        snapshot: string;
        promise: Promise<boolean>;
    } | null>(null);

    const mounted = useRef(true);

    const save = (): Promise<boolean> => {
        const data = snapshot();

        if (queuedSave.current?.snapshot === data) {
            return queuedSave.current.promise;
        }

        const promise = saveQueue.current.then(async () => {
            if (!mounted.current) return false;

            setSaveStatus("Enregistrement...");

            try {
                const token = document.cookie
                    .split("; ")
                    .find((cookie) => cookie.startsWith("XSRF-TOKEN="))
                    ?.slice("XSRF-TOKEN=".length);

                if (!token) {
                    throw new Error(
                        "Session expirée. Actualisez la page avant de réessayer.",
                    );
                }

                const response = await fetch(`/surveys/${survey.id}`, {
                    method: "PUT",
                    credentials: "same-origin",
                    headers: {
                        Accept: "application/json",
                        "Content-Type": "application/json",
                        "X-XSRF-TOKEN": decodeURIComponent(token),
                        "X-Requested-With": "XMLHttpRequest",
                    },
                    body: JSON.stringify({
                        data: JSON.parse(data),
                    }),
                });

                if (!response.ok) {
                    if (response.status === 422) {
                        const body: {
                            message?: string;
                            errors?: Record<string, string[]>;
                        } = await response.json();

                        throw new Error(
                            Object.values(body.errors ?? {}).flat()[0] ??
                                body.message ??
                                "Le survey est invalide.",
                        );
                    }

                    throw new Error(
                        `L’enregistrement a échoué (${response.status}).`,
                    );
                }

                savedSnapshot.current = data;

                if (mounted.current) {
                    setErrors({});

                    setSaveStatus(
                        snapshot() === data && !hasUnappliedJson()
                            ? "Enregistré"
                            : "Modifications en attente",
                    );
                }

                return true;
            } catch (error) {
                const message =
                    error instanceof Error
                        ? error.message
                        : "L’enregistrement a échoué.";

                if (mounted.current) {
                    setSaveStatus(`Échec : ${message}`);
                    setErrors({ data: message });
                    toast.error(message);
                }

                return false;
            }
        });

        queuedSave.current = {
            snapshot: data,
            promise,
        };

        saveQueue.current = promise.then(() => {
            if (queuedSave.current?.promise === promise) {
                queuedSave.current = null;
            }
        });

        return promise;
    };

    // Auto-save configuration
    useEffect(() => {
        mounted.current = true;
        creator.autoSaveEnabled = true;

        const saveChanges = (
            saveNo: number,
            callback: (saveNo: number, success: boolean) => void,
        ) => {
            void save().then((success) => callback(saveNo, success));
        };

        creator.saveSurveyFunc = saveChanges;
        creator.saveThemeFunc = saveChanges;

        const markPending = () => {
            setSaveStatus("Modifications en attente");
        };

        creator.onModified.add(markPending);
        creator.themeEditor.onThemeSelected.add(markPending);
        creator.themeEditor.onThemePropertyChanged.add(markPending);

        const warnBeforeUnload = (event: BeforeUnloadEvent) => {
            if (
                snapshot() !== savedSnapshot.current ||
                queuedSave.current ||
                hasUnappliedJson()
            ) {
                event.preventDefault();
            }
        };

        const removeNavigationListener = router.on("before", () => {
            if (
                snapshot() !== savedSnapshot.current ||
                queuedSave.current ||
                hasUnappliedJson()
            ) {
                return window.confirm(
                    "Des modifications ne sont pas enregistrées. Quitter cette page ?",
                );
            }
        });

        window.addEventListener("beforeunload", warnBeforeUnload);

        return () => {
            mounted.current = false;
            creator.autoSaveEnabled = false;
            creator.saveSurveyFunc = undefined;
            creator.saveThemeFunc = undefined;

            creator.onModified.remove(markPending);
            creator.themeEditor.onThemeSelected.remove(markPending);
            creator.themeEditor.onThemePropertyChanged.remove(markPending);

            removeNavigationListener();
            window.removeEventListener("beforeunload", warnBeforeUnload);
        };
    }, [creator, survey.id]);

    // Fullscreen state
    useEffect(() => {
        const syncFullscreenState = () => {
            setIsFullscreen(document.fullscreenElement === designerRef.current);
        };

        document.addEventListener("fullscreenchange", syncFullscreenState);

        return () => {
            document.removeEventListener(
                "fullscreenchange",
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
                    navigationUI: "hide",
                });
            }
        } catch {
            toast.error("Le mode plein écran n'est pas disponible.");
        }
    };

    // Toggle auto-save
    const toggleAutoSave = () => {
        const enabled = !autoSave;

        creator.autoSaveEnabled = enabled;
        setAutoSave(enabled);

        setSaveStatus(
            enabled
                ? "Enregistrement automatique activé"
                : "Enregistrement automatique désactivé",
        );

        if (
            snapshot() !== savedSnapshot.current ||
            queuedSave.current ||
            hasUnappliedJson()
        ) {
            if (creator.applyPendingChanges()) {
                creator.saveSurvey();
            }
        }
    };

    // Add custom actions to SurveyJS toolbar
    useEffect(() => {
        const fullscreenAction = new Action({
            id: "custom-fullscreen",
            title: isFullscreen ? "Quitter le plein écran" : "Plein écran",
            showTitle: false,
            iconName: isFullscreen
                ? "icon-collapseall-24x24"
                : "icon-maximize-16x16",
            action: () => {
                void toggleFullscreen();
            },
        });

        const autoSaveAction = new Action({
            id: "custom-auto-save",
            title: autoSave ? "Désactiver Auto Save" : "Activer Auto Save",
            iconName: "icon-save-24x24",
            showTitle: false,
            action: toggleAutoSave,
        });

        creator.addTab({
            name: "custom-ai-chat",
            plugin: aiChatPlugin,
            title: "Chat avec l’IA",
            componentName: "svc-tab-ai-chat",
            index: 1,
        });

        const actions = [fullscreenAction, autoSaveAction];

        creator.toolbar.actions.push(...actions);

        return () => {
            actions.forEach((action) => {
                const index = creator.toolbar.actions.indexOf(action);

                if (index !== -1) {
                    creator.toolbar.actions.splice(index, 1);
                }
            });
        };
    }, [creator, autoSave, isFullscreen]);

    // Manual save
    const submit = async () => {
        if (!creator.applyPendingChanges()) {
            const message = "Corrigez les erreurs du JSON avant d’enregistrer.";

            setErrors({ data: message });
            setSaveStatus(`Échec : ${message}`);
            toast.error(message);
            return;
        }

        setProcessing(true);
        creator.autoSaveEnabled = false;
        creator.saveSurvey();

        const success = await save();

        if (success && snapshot() === savedSnapshot.current) {
            toast.success("Survey enregistré.");
            router.visit(`/surveys/${survey.id}`);
        } else {
            creator.autoSaveEnabled = autoSave;
            setProcessing(false);
        }
    };

    return (
        <>
            <Head title="Designer du survey" />

            <div className="space-y-6 p-4">
                {/* Page header */}
                <div className="mb-0 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div className="flex items-start gap-3">
                        <Button variant="outline" size="icon" asChild>
                            <Link
                                href={`/surveys/${survey.id}`}
                                aria-label="Retour"
                            >
                                <ArrowLeft />
                            </Link>
                        </Button>

                        <div className="space-y-1">
                            <Heading
                                title="Designer du survey"
                                description="Composez le questionnaire, personnalisez son thème et configurez sa logique avec SurveyJS."
                            />

                            <p
                                className="text-xs text-muted-foreground"
                                role="status"
                            >
                                {saveStatus}
                            </p>
                        </div>
                    </div>

                    <Button
                        type="button"
                        onClick={submit}
                        disabled={processing}
                    >
                        <Check />
                        Enregistrer
                    </Button>
                </div>

                <InputError message={errors.data} />

                {/* SurveyJS Designer */}
                <div
                    ref={designerRef}
                    className="relative h-[calc(100vh-220px)] min-h-[500px] overflow-hidden rounded-xl border bg-background [&:fullscreen]:h-screen [&:fullscreen]:w-screen [&:fullscreen]:rounded-none [&:fullscreen]:border-0"
                >
                    <div className="h-full" inert={processing}>
                        <SurveyCreatorComponent
                            style={{
                                height: "100%",
                                width: "100%",
                            }}
                            creator={creator}
                        />
                    </div>

                    {/* AI Chat Modal */}
                    <Dialog open={chatOpen} onOpenChange={setChatOpen}>
                        <DialogPortal container={designerRef.current}>
                            <DialogOverlay className="z-[200]" />

                            <DialogPrimitive.Content
                                aria-describedby={undefined}
                                className="fixed top-1/2 left-1/2 z-[201] grid w-[calc(100%-2rem)] max-w-lg -translate-x-1/2 -translate-y-1/2 gap-4 rounded-lg border bg-background p-6 shadow-lg"
                            >
                                <DialogHeader>
                                    <DialogTitle>Chat avec l’IA</DialogTitle>
                                </DialogHeader>

                                <DialogPrimitive.Close
                                    className="absolute top-4 right-4 rounded-sm opacity-70 hover:opacity-100"
                                    aria-label="Fermer"
                                >
                                    <X className="size-4" />
                                </DialogPrimitive.Close>
                            </DialogPrimitive.Content>
                        </DialogPortal>
                    </Dialog>
                </div>

                {/* Bottom actions */}
                <div className="flex flex-wrap justify-end gap-2 border-t pt-4">
                    <Button variant="outline" type="button" asChild>
                        <Link href={`/surveys/${survey.id}`}>Annuler</Link>
                    </Button>

                    <Button
                        type="button"
                        onClick={submit}
                        disabled={processing}
                    >
                        <Check />
                        Enregistrer
                    </Button>
                </div>
            </div>
        </>
    );
}

SurveyDesigner.layout = {
    breadcrumbs: [
        { title: "Surveys", href: "/surveys" },
        { title: "Éditeur SurveyJS", href: "#" },
    ],
};
