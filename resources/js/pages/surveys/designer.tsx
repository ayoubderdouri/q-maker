import "survey-core/i18n/english";
import "survey-creator-core/i18n/english";

import { Head, Link, router } from "@inertiajs/react";
import { Action, Base } from "survey-core";
import { ArrowLeft, Check } from "lucide-react";
import React, { useEffect, useRef, useState } from "react";
import type { TabJsonEditorBasePlugin } from "survey-creator-core";
import { SurveyCreator, SurveyCreatorComponent } from "survey-creator-react";
import { ReactElementFactory } from "survey-react-ui";
import { toast } from "sonner";

import Heading from "@/components/heading";
import InputError from "@/components/input-error";
import { Button } from "@/components/ui/button";
import { surveyTheme } from "@/lib/survey";
import type { Survey } from "@/types";

type AiVersion = {
    id: string;
    version: number;
    data: Record<string, unknown>;
    prompt: string | null;
    source_type: string;
    created_at: string | null;
};

function AiAssistantTab({
    creator,
}: {
    creator: SurveyCreator & { qMakerSurvey: Survey };
}) {
    const survey = creator.qMakerSurvey;
    const [prompt, setPrompt] = useState("");
    const [document, setDocument] = useState<File | null>(null);
    const [generated, setGenerated] = useState<Record<string, unknown> | null>(
        null,
    );
    const [sourceType, setSourceType] = useState("prompt");
    const [generating, setGenerating] = useState(false);
    const [versions, setVersions] = useState<AiVersion[]>([]);
    const [loadingVersions, setLoadingVersions] = useState(true);

    const csrfToken = () => {
        const token = documentCookieToken();
        if (!token) throw new Error("Session expirée. Actualisez la page.");
        return token;
    };

    const requestHeaders = () => ({
        Accept: "application/json",
        "X-XSRF-TOKEN": csrfToken(),
        "X-Requested-With": "XMLHttpRequest",
    });

    useEffect(() => {
        const loadVersions = async () => {
            try {
                const response = await fetch(`/surveys/${survey.id}/versions`, {
                    credentials: "same-origin",
                    headers: requestHeaders(),
                });
                if (response.ok) {
                    const body = await response.json();
                    setVersions(body.versions ?? []);
                }
            } finally {
                setLoadingVersions(false);
            }
        };
        void loadVersions();
    }, [survey.id]);

    const generate = async () => {
        if (!prompt.trim() && !document) {
            toast.error("Ajoutez un prompt ou un document.");
            return;
        }

        setGenerating(true);
        try {
            const form = new FormData();
            if (prompt.trim()) form.append("prompt", prompt.trim());
            if (document) form.append("document", document);

            const response = await fetch(`/surveys/${survey.id}/ai/generate`, {
                method: "POST",
                credentials: "same-origin",
                headers: requestHeaders(),
                body: form,
            });
            const body = await response.json();
            if (!response.ok)
                throw new Error(body.message ?? "La génération a échoué.");

            setGenerated(body.data);
            setSourceType(body.source_type);
            toast.success("Survey généré.");
        } catch (error) {
            toast.error(
                error instanceof Error
                    ? error.message
                    : "La génération a échoué.",
            );
        } finally {
            setGenerating(false);
        }
    };

    const apply = async () => {
        if (!generated) return;
        if (!window.confirm("Appliquer cette génération au Designer ?")) return;

        try {
            const response = await fetch(`/surveys/${survey.id}/ai/apply`, {
                method: "POST",
                credentials: "same-origin",
                headers: {
                    ...requestHeaders(),
                    "Content-Type": "application/json",
                },
                body: JSON.stringify({
                    data: generated,
                    prompt: prompt.trim() || null,
                    source_type: sourceType,
                }),
            });
            const body = await response.json();
            if (!response.ok)
                throw new Error(body.message ?? "L’application a échoué.");

            creator.JSON = generated;
            creator.applyPendingChanges();
            creator.switchTab("designer");
            toast.success(`Génération appliquée (version ${body.version}).`);
            setGenerated(null);

            const versionsResponse = await fetch(
                `/surveys/${survey.id}/versions`,
                {
                    credentials: "same-origin",
                    headers: requestHeaders(),
                },
            );
            if (versionsResponse.ok) {
                const versionsBody = await versionsResponse.json();
                setVersions(versionsBody.versions ?? []);
            }
        } catch (error) {
            toast.error(
                error instanceof Error
                    ? error.message
                    : "L’application a échoué.",
            );
        }
    };

    const restore = async (version: AiVersion) => {
        if (!window.confirm(`Restaurer la version ${version.version} ?`))
            return;
        try {
            const response = await fetch(
                `/surveys/${survey.id}/versions/${version.id}/restore`,
                {
                    method: "POST",
                    credentials: "same-origin",
                    headers: requestHeaders(),
                },
            );
            const body = await response.json();
            if (!response.ok)
                throw new Error(body.message ?? "La restauration a échoué.");

            creator.JSON = body.data;
            creator.applyPendingChanges();
            toast.success(`Version ${version.version} restaurée.`);
            const versionsResponse = await fetch(
                `/surveys/${survey.id}/versions`,
                {
                    credentials: "same-origin",
                    headers: requestHeaders(),
                },
            );
            if (versionsResponse.ok) {
                const versionsBody = await versionsResponse.json();
                setVersions(versionsBody.versions ?? []);
            }
        } catch (error) {
            toast.error(
                error instanceof Error
                    ? error.message
                    : "La restauration a échoué.",
            );
        }
    };

    const questionCount = generated
        ? countSurveyElements(
              generated.pages as unknown[] | undefined,
              generated.elements as unknown[] | undefined,
          )
        : 0;

    return (
        <div className="mx-auto grid h-full min-h-0 w-full max-w-7xl grid-cols-1 gap-5 overflow-y-auto overscroll-contain p-4 md:p-6 xl:grid-cols-[minmax(0,1fr)_300px]">
            <section className="min-w-0 space-y-5">
                <div className="flex items-start gap-3 rounded-xl border bg-card p-4">
                    <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                        <span className="text-lg" aria-hidden="true">
                            ✦
                        </span>
                    </div>
                    <div className="min-w-0">
                        <h2 className="font-semibold">
                            Créer avec l’intelligence artificielle
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Décrivez votre besoin ou importez un document. Vous
                            pourrez vérifier le résultat avant de l’appliquer.
                        </p>
                    </div>
                </div>

                <div className="space-y-4 rounded-xl border bg-card p-4 md:p-5">
                    <label className="block space-y-2">
                        <span className="text-sm font-medium">
                            Votre instruction
                        </span>
                        <textarea
                            className="min-h-36 w-full resize-y rounded-lg border bg-background p-3 text-sm outline-none transition focus-visible:ring-2 focus-visible:ring-ring"
                            value={prompt}
                            onChange={(event) => setPrompt(event.target.value)}
                            placeholder="Ex. : Créer un questionnaire de satisfaction de 10 questions avec une échelle de 1 à 5..."
                        />
                        <span className="block text-xs text-muted-foreground">
                            Précisez le thème, le public cible, le nombre de
                            questions et le type de réponses souhaité.
                        </span>
                    </label>

                    <div className="space-y-2">
                        <span className="text-sm font-medium">
                            Document de référence{" "}
                            <span className="font-normal text-muted-foreground">
                                (facultatif)
                            </span>
                        </span>
                        <label className="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border border-dashed bg-muted/30 px-4 py-6 text-center transition hover:bg-muted/60">
                            <span className="text-sm font-medium">
                                {document
                                    ? document.name
                                    : "Choisir un fichier PDF, DOCX ou TXT"}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                Le contenu du document servira de contexte à la
                                génération.
                            </span>
                            <input
                                className="sr-only"
                                type="file"
                                accept=".pdf,.docx,.txt,application/pdf,text/plain"
                                onChange={(event) =>
                                    setDocument(event.target.files?.[0] ?? null)
                                }
                            />
                        </label>
                        {document && (
                            <button
                                type="button"
                                className="text-xs text-muted-foreground underline underline-offset-4 hover:text-foreground"
                                onClick={() => setDocument(null)}
                            >
                                Retirer le document
                            </button>
                        )}
                    </div>

                    <div className="flex flex-col gap-2 border-t pt-4 sm:flex-row sm:items-center sm:justify-between">
                        <p className="text-xs text-muted-foreground">
                            La génération ne modifie pas le questionnaire tant
                            que vous ne l’appliquez pas.
                        </p>
                        <Button
                            type="button"
                            onClick={() => void generate()}
                            disabled={
                                generating || (!prompt.trim() && !document)
                            }
                            className="shrink-0"
                        >
                            {generating
                                ? "Génération en cours..."
                                : "Générer le questionnaire"}
                        </Button>
                    </div>
                </div>

                {generated && (
                    <div className="space-y-4 rounded-xl border border-primary/30 bg-card p-4 md:p-5">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h3 className="font-semibold">
                                    Résultat généré
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {questionCount} question(s) détectée(s).
                                    Vérifiez le contenu avant de l’appliquer.
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setGenerated(null)}
                                >
                                    Ignorer
                                </Button>
                                <Button
                                    type="button"
                                    onClick={() => void apply()}
                                >
                                    Appliquer au Designer
                                </Button>
                            </div>
                        </div>
                        <details className="rounded-lg border bg-muted/30">
                            <summary className="cursor-pointer px-3 py-2 text-sm font-medium">
                                Afficher le JSON généré
                            </summary>
                            <pre className="max-h-80 overflow-auto border-t p-3 text-xs">
                                {JSON.stringify(generated, null, 2)}
                            </pre>
                        </details>
                    </div>
                )}
            </section>

            <aside className="min-w-0">
                <div className="overflow-hidden rounded-xl border bg-card">
                    <div className="border-b p-4">
                        <h3 className="font-semibold">Historique</h3>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Retrouvez et restaurez vos versions précédentes.
                        </p>
                    </div>
                    <div className="space-y-3 p-3">
                        {loadingVersions && (
                            <p className="px-1 py-3 text-sm text-muted-foreground">
                                Chargement de l’historique...
                            </p>
                        )}
                        {!loadingVersions && versions.length === 0 && (
                            <div className="rounded-lg border border-dashed px-3 py-6 text-center">
                                <p className="text-sm font-medium">
                                    Aucune version
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Les versions appliquées apparaîtront ici.
                                </p>
                            </div>
                        )}
                        {versions.map((version) => (
                            <div
                                key={version.id}
                                className="space-y-3 rounded-lg border p-3"
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <p className="text-sm font-medium">
                                            Version {version.version}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {version.source_type === "restore"
                                                ? "Restauration"
                                                : "Génération IA"}
                                        </p>
                                    </div>
                                    <span className="rounded-full bg-muted px-2 py-1 text-[11px] text-muted-foreground">
                                        {version.source_type === "restore"
                                            ? "Restaurée"
                                            : "IA"}
                                    </span>
                                </div>
                                {version.prompt && (
                                    <p className="line-clamp-3 text-xs text-muted-foreground">
                                        {version.prompt}
                                    </p>
                                )}
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="w-full"
                                    onClick={() => void restore(version)}
                                >
                                    Restaurer cette version
                                </Button>
                            </div>
                        ))}
                    </div>
                </div>
            </aside>
        </div>
    );
}

function documentCookieToken(): string | undefined {
    const value = document.cookie
        .split("; ")
        .find((cookie) => cookie.startsWith("XSRF-TOKEN="))
        ?.slice("XSRF-TOKEN=".length);

    return value ? decodeURIComponent(value) : undefined;
}

function countSurveyElements(pages?: unknown[], elements?: unknown[]): number {
    const countArray = (items: unknown[] = []): number =>
        items.reduce<number>((count, item) => {
            if (!item || typeof item !== "object") return count;
            const element = item as Record<string, unknown>;
            const nested = countArray(
                element.elements as unknown[] | undefined,
            );
            return count + (typeof element.type === "string" ? 1 : 0) + nested;
        }, 0);

    return (
        countArray(elements) +
        (pages ?? []).reduce<number>((count, page) => {
            if (!page || typeof page !== "object") return count;
            const pageValue = page as Record<string, unknown>;
            return (
                count + countArray(pageValue.elements as unknown[] | undefined)
            );
        }, 0)
    );
}

ReactElementFactory.Instance.registerElement("svc-tab-ai-chat", (props) =>
    React.createElement(AiAssistantTab, props),
);

export default function SurveyDesigner({ survey }: { survey: Survey }) {
    const designerRef = useRef<HTMLDivElement>(null);

    const [isFullscreen, setIsFullscreen] = useState(false);
    const [autoSave, setAutoSave] = useState(true);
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
        (model as SurveyCreator & { qMakerSurvey: Survey }).qMakerSurvey =
            survey;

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

    // Register the custom tab only once. React StrictMode replays effects in
    // development while preserving refs, so this guard prevents duplicate tabs.
    const aiTabRegistered = useRef(false);

    useEffect(() => {
        if (aiTabRegistered.current) return;

        const aiChatPlugin = {
            activate: () => {},
            deactivate: () => true,
            model: new Base(),
        };

        creator.addTab({
            name: "custom-ai-chat",
            plugin: aiChatPlugin,
            title: "Assistant IA",
            componentName: "svc-tab-ai-chat",
            index: 1,
        });

        aiTabRegistered.current = true;
    }, [creator]);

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
            css: autoSave ? "autosave-enabled" : "autosave-disabled",
            action: toggleAutoSave,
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
