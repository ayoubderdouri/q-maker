import {
    Bot,
    FileText,
    History,
    LoaderCircle,
    MessageSquarePlus,
    Paperclip,
    Plus,
    RotateCcw,
    Send,
    Trash2,
    UserRound,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { aiRequest, ApiError } from '@/lib/ai';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import type {
    AiConversation,
    AiConversationFile,
    AiConversationSummary,
    SurveyData,
} from '@/types';

type Props = {
    visible: boolean;
    surveyId?: string;
    conversationId: string | null;
    onConversationChange: (conversationId: string | null) => void;
    getDraft: () => SurveyData;
    getDraftRevision: () => number;
    applyDraft: (draft: SurveyData) => void;
};

type ConversationResponse = { conversation: AiConversation };
type PendingDraft = {
    draft: SurveyData;
    revision: number;
    clientRevision: number;
};

export default function AiChatPanel({
    visible,
    surveyId,
    conversationId,
    onConversationChange,
    getDraft,
    getDraftRevision,
    applyDraft,
}: Props) {
    const [open, setOpen] = useState(false);
    const [conversation, setConversation] = useState<AiConversation | null>(
        null,
    );
    const [conversations, setConversations] = useState<AiConversationSummary[]>(
        [],
    );
    const [input, setInput] = useState('');
    const [busy, setBusy] = useState(false);
    const [loading, setLoading] = useState(false);
    const [tab, setTab] = useState<'chat' | 'history' | 'versions'>('chat');
    const [selectedFiles, setSelectedFiles] = useState<string[]>([]);
    const [pendingDraft, setPendingDraft] = useState<PendingDraft | null>(null);
    const endRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (open) {
            void loadConversations();
            if (conversationId && conversation?.id !== conversationId) {
                void selectConversation(conversationId);
            }
        }
        // Loading is intentionally triggered by opening or the active ID.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, conversationId]);

    useEffect(() => {
        endRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, [conversation?.messages.length, open]);

    const loadConversations = async () => {
        setLoading(true);
        try {
            const query = surveyId
                ? `?survey_id=${encodeURIComponent(surveyId)}`
                : '';
            const result = await aiRequest<{
                conversations: AiConversationSummary[];
            }>(`/ai/conversations${query}`);
            setConversations(result.conversations);
        } catch (error) {
            showError(error);
        } finally {
            setLoading(false);
        }
    };

    const createConversation = async (): Promise<AiConversation> => {
        const result = await aiRequest<ConversationResponse>(
            '/ai/conversations',
            {
                method: 'POST',
                body: JSON.stringify({
                    survey_id: surveyId ?? null,
                    draft_data: getDraft(),
                }),
            },
        );
        setConversation(result.conversation);
        onConversationChange(result.conversation.id);
        await loadConversations();
        return result.conversation;
    };

    const selectConversation = async (id: string) => {
        if (
            (conversation?.draft_revision ?? 0) + getDraftRevision() > 0 &&
            !window.confirm(
                'Remplacer le brouillon actuel par celui de cette conversation ?',
            )
        ) {
            return;
        }

        setLoading(true);
        try {
            const result = await aiRequest<ConversationResponse>(
                `/ai/conversations/${id}`,
            );
            setConversation(result.conversation);
            onConversationChange(id);
            applyDraft(result.conversation.draft_data);
            setSelectedFiles([]);
            setTab('chat');
        } catch (error) {
            showError(error);
        } finally {
            setLoading(false);
        }
    };

    const ensureConversation = async () =>
        conversation ?? (await createConversation());

    const send = async () => {
        const message = input.trim();
        if (!message || busy) return;

        setBusy(true);
        try {
            const active = await ensureConversation();
            const clientRevision = getDraftRevision();
            const result = await aiRequest<ConversationResponse>(
                `/ai/conversations/${active.id}/messages`,
                {
                    method: 'POST',
                    body: JSON.stringify({
                        content: message,
                        draft_data: getDraft(),
                        expected_revision: active.draft_revision,
                        file_ids: selectedFiles,
                    }),
                },
            );

            setInput('');
            setSelectedFiles([]);
            setConversation(result.conversation);
            if (getDraftRevision() === clientRevision) {
                applyDraft(result.conversation.draft_data);
            } else {
                setPendingDraft({
                    draft: result.conversation.draft_data,
                    revision: result.conversation.draft_revision,
                    clientRevision: getDraftRevision(),
                });
                toast.warning('L’éditeur a changé pendant la réponse de l’IA.');
            }
        } catch (error) {
            if (error instanceof ApiError && error.status === 409) {
                const data = error.data as {
                    draft_data?: SurveyData;
                    draft_revision?: number;
                };
                if (data.draft_data && data.draft_revision !== undefined) {
                    setConversation((current) =>
                        current
                            ? {
                                  ...current,
                                  draft_data: data.draft_data!,
                                  draft_revision: data.draft_revision!,
                              }
                            : current,
                    );
                }
            }
            showError(error);
        } finally {
            setBusy(false);
        }
    };

    const uploadFile = async (file: File) => {
        setBusy(true);
        try {
            const active = await ensureConversation();
            const formData = new FormData();
            formData.append('file', file);
            const result = await aiRequest<{ file: { id: string } }>(
                `/ai/conversations/${active.id}/files`,
                { method: 'POST', body: formData },
            );
            void pollFile(active.id, result.file.id);
        } catch (error) {
            showError(error);
        } finally {
            setBusy(false);
        }
    };

    const pollFile = async (conversationId: string, fileId: string) => {
        let attempts = 0;
        const timer = window.setInterval(() => {
            void (async () => {
                attempts++;
                try {
                    const result = await aiRequest<{
                        file: AiConversationFile;
                    }>(`/ai/conversations/${conversationId}/files/${fileId}`);
                    if (result.file.processing_status === 'failed') {
                        window.clearInterval(timer);
                        toast.error('Le document n’a pas pu être traité.');
                        await refreshConversation();
                    } else if (result.file.processing_status === 'completed') {
                        window.clearInterval(timer);
                        setSelectedFiles((current) => [...current, fileId]);
                        await refreshConversation();
                        toast.success('Document prêt.');
                    } else if (attempts >= 150) {
                        window.clearInterval(timer);
                        toast.error(
                            'Le traitement du document prend trop de temps.',
                        );
                    }
                } catch (error) {
                    window.clearInterval(timer);
                    showError(error);
                }
            })();
        }, 2000);
    };

    const refreshConversation = async () => {
        if (!conversation) return;
        const result = await aiRequest<ConversationResponse>(
            `/ai/conversations/${conversation.id}`,
        );
        setConversation(result.conversation);
    };

    const restoreVersion = async (versionId: string) => {
        if (!conversation || !window.confirm('Restaurer cette version ?'))
            return;
        setBusy(true);
        try {
            const result = await aiRequest<ConversationResponse>(
                `/ai/conversations/${conversation.id}/versions/${versionId}/restore`,
                {
                    method: 'POST',
                    body: JSON.stringify({
                        expected_revision: conversation.draft_revision,
                    }),
                },
            );
            setConversation(result.conversation);
            applyDraft(result.conversation.draft_data);
            toast.success('Version restaurée sans supprimer l’historique.');
            setTab('chat');
        } catch (error) {
            showError(error);
        } finally {
            setBusy(false);
        }
    };

    const keepManualDraft = async () => {
        if (!conversation || !pendingDraft) return;
        setBusy(true);
        try {
            const result = await aiRequest<{
                draft_data: SurveyData;
                draft_revision: number;
            }>(`/ai/conversations/${conversation.id}/draft`, {
                method: 'PATCH',
                body: JSON.stringify({
                    draft_data: getDraft(),
                    expected_revision: pendingDraft.revision,
                }),
            });
            setConversation((current) =>
                current
                    ? {
                          ...current,
                          draft_data: result.draft_data,
                          draft_revision: result.draft_revision,
                      }
                    : current,
            );
            setPendingDraft(null);
            toast.success('Vos modifications manuelles ont été conservées.');
        } catch (error) {
            showError(error);
        } finally {
            setBusy(false);
        }
    };

    const deleteConversation = async (id: string) => {
        if (!window.confirm('Supprimer définitivement cette conversation ?')) {
            return;
        }
        try {
            await aiRequest(`/ai/conversations/${id}`, { method: 'DELETE' });
            if (conversation?.id === id) {
                setConversation(null);
                onConversationChange(null);
            }
            await loadConversations();
        } catch (error) {
            showError(error);
        }
    };

    const renameConversation = async () => {
        if (!conversation) return;
        const title = window.prompt(
            'Nom de la conversation',
            conversation.title,
        );
        if (!title?.trim()) return;
        try {
            await aiRequest(`/ai/conversations/${conversation.id}`, {
                method: 'PATCH',
                body: JSON.stringify({ title: title.trim() }),
            });
            await refreshConversation();
            await loadConversations();
        } catch (error) {
            showError(error);
        }
    };

    const showError = (error: unknown) => {
        toast.error(
            error instanceof Error
                ? error.message
                : 'Une erreur inattendue est survenue.',
        );
    };

    if (!visible) {
        return null;
    }

    return (
        <>
            {!open && (
                <Button
                    type="button"
                    className="fixed right-5 bottom-5 z-50 size-12 rounded-full shadow-xl"
                    onClick={() => setOpen(true)}
                    aria-label="Ouvrir l’assistant IA"
                    title="Assistant IA"
                >
                    <Bot />
                </Button>
            )}

            {open && (
                <Card className="fixed right-3 bottom-3 z-50 flex h-[min(720px,calc(100dvh-1.5rem))] w-[min(440px,calc(100vw-1.5rem))] flex-col overflow-hidden border shadow-2xl">
                    <CardHeader className="border-b py-4">
                        <div className="flex items-start justify-between gap-3">
                            <div className="min-w-0">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Bot className="size-5" />
                                    Assistant Survey
                                </CardTitle>
                                <CardDescription className="truncate">
                                    {conversation?.title ??
                                        'Décrivez le questionnaire à créer.'}
                                </CardDescription>
                            </div>
                            <div className="flex gap-1">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    onClick={renameConversation}
                                    disabled={!conversation}
                                    aria-label="Renommer la conversation"
                                >
                                    <MessageSquarePlus />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    onClick={() => setOpen(false)}
                                    aria-label="Masquer l’assistant"
                                >
                                    <X />
                                </Button>
                            </div>
                        </div>
                        <div className="grid grid-cols-3 gap-1 pt-2">
                            <Button
                                type="button"
                                size="sm"
                                variant={tab === 'chat' ? 'secondary' : 'ghost'}
                                onClick={() => setTab('chat')}
                            >
                                Chat
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant={
                                    tab === 'history' ? 'secondary' : 'ghost'
                                }
                                onClick={() => setTab('history')}
                            >
                                <History />
                                Historique
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant={
                                    tab === 'versions' ? 'secondary' : 'ghost'
                                }
                                onClick={() => setTab('versions')}
                            >
                                <RotateCcw />
                                Versions
                            </Button>
                        </div>
                    </CardHeader>

                    <CardContent className="flex min-h-0 flex-1 flex-col p-0">
                        {tab === 'chat' && (
                            <>
                                <div className="flex-1 space-y-4 overflow-y-auto p-4">
                                    {conversation?.messages.length ? (
                                        conversation.messages.map((message) => (
                                            <div
                                                key={message.id}
                                                className={`flex gap-2 ${
                                                    message.role === 'user'
                                                        ? 'justify-end'
                                                        : ''
                                                }`}
                                            >
                                                {message.role ===
                                                    'assistant' && (
                                                    <Bot className="mt-1 size-5 shrink-0" />
                                                )}
                                                <div
                                                    className={`max-w-[85%] rounded-2xl px-3 py-2 text-sm whitespace-pre-wrap ${
                                                        message.role === 'user'
                                                            ? 'bg-primary text-primary-foreground'
                                                            : 'bg-muted'
                                                    } ${
                                                        message.status ===
                                                        'failed'
                                                            ? 'border border-destructive'
                                                            : ''
                                                    }`}
                                                >
                                                    {message.content}
                                                    {message.files.length >
                                                        0 && (
                                                        <div className="mt-2 space-y-1 border-t border-current/20 pt-2 text-xs">
                                                            {message.files.map(
                                                                (file) => (
                                                                    <div
                                                                        key={
                                                                            file.id
                                                                        }
                                                                        className="flex items-center gap-1"
                                                                    >
                                                                        <FileText className="size-3" />
                                                                        {
                                                                            file.original_name
                                                                        }
                                                                    </div>
                                                                ),
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                                {message.role === 'user' && (
                                                    <UserRound className="mt-1 size-5 shrink-0" />
                                                )}
                                            </div>
                                        ))
                                    ) : (
                                        <div className="mx-auto max-w-xs py-10 text-center text-sm text-muted-foreground">
                                            Créez un quiz depuis un sujet,
                                            modifiez le brouillon ou ajoutez un
                                            PDF/DOCX de référence.
                                        </div>
                                    )}
                                    <div ref={endRef} />
                                </div>

                                {pendingDraft && (
                                    <div className="space-y-2 border-t bg-amber-500/10 p-3 text-sm">
                                        <p>
                                            Vos changements manuels et le
                                            résultat IA divergent. Choisissez la
                                            version à conserver.
                                        </p>
                                        <div className="flex gap-2">
                                            <Button
                                                type="button"
                                                size="sm"
                                                onClick={() => {
                                                    applyDraft(
                                                        pendingDraft.draft,
                                                    );
                                                    setPendingDraft(null);
                                                }}
                                            >
                                                Utiliser l’IA
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={busy}
                                                onClick={keepManualDraft}
                                            >
                                                Garder mes changements
                                            </Button>
                                        </div>
                                    </div>
                                )}

                                <div className="space-y-2 border-t p-3">
                                    {conversation?.files.some(
                                        (file) =>
                                            file.processing_status !==
                                            'completed',
                                    ) && (
                                        <div className="flex items-center gap-2 text-xs text-muted-foreground">
                                            <LoaderCircle className="size-3 animate-spin" />
                                            Traitement d’un document…
                                        </div>
                                    )}
                                    {selectedFiles.length > 0 && (
                                        <div className="text-xs text-muted-foreground">
                                            {selectedFiles.length} document(s)
                                            attaché(s)
                                        </div>
                                    )}
                                    <div className="flex items-end gap-2">
                                        <label className="inline-flex">
                                            <input
                                                type="file"
                                                accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                                                className="sr-only"
                                                disabled={busy}
                                                onChange={(event) => {
                                                    const file =
                                                        event.target.files?.[0];
                                                    if (file)
                                                        void uploadFile(file);
                                                    event.target.value = '';
                                                }}
                                            />
                                            <span className="inline-flex size-9 cursor-pointer items-center justify-center rounded-md border bg-background hover:bg-accent">
                                                <Paperclip className="size-4" />
                                            </span>
                                        </label>
                                        <textarea
                                            value={input}
                                            onChange={(event) =>
                                                setInput(event.target.value)
                                            }
                                            onKeyDown={(event) => {
                                                if (
                                                    event.key === 'Enter' &&
                                                    !event.shiftKey
                                                ) {
                                                    event.preventDefault();
                                                    void send();
                                                }
                                            }}
                                            rows={2}
                                            maxLength={12000}
                                            placeholder="Ex. Ajoute cinq questions…"
                                            className="min-h-16 flex-1 resize-none rounded-md border bg-background px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-ring"
                                        />
                                        <Button
                                            type="button"
                                            size="icon"
                                            disabled={busy || !input.trim()}
                                            onClick={() => void send()}
                                            aria-label="Envoyer"
                                        >
                                            {busy ? (
                                                <LoaderCircle className="animate-spin" />
                                            ) : (
                                                <Send />
                                            )}
                                        </Button>
                                    </div>
                                </div>
                            </>
                        )}

                        {tab === 'history' && (
                            <div className="flex-1 space-y-3 overflow-y-auto p-4">
                                <Button
                                    type="button"
                                    className="w-full"
                                    onClick={() => {
                                        void createConversation();
                                    }}
                                >
                                    <Plus />
                                    Nouvelle conversation
                                </Button>
                                {loading && (
                                    <div className="flex justify-center py-8">
                                        <LoaderCircle className="animate-spin" />
                                    </div>
                                )}
                                {conversations.map((item) => (
                                    <div
                                        key={item.id}
                                        className="flex items-center gap-2 rounded-lg border p-2"
                                    >
                                        <button
                                            type="button"
                                            className="min-w-0 flex-1 text-left"
                                            onClick={() =>
                                                void selectConversation(item.id)
                                            }
                                        >
                                            <div className="truncate text-sm font-medium">
                                                {item.title}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {item.updated_at
                                                    ? new Date(
                                                          item.updated_at,
                                                      ).toLocaleString()
                                                    : ''}
                                            </div>
                                        </button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            onClick={() =>
                                                void deleteConversation(item.id)
                                            }
                                            aria-label="Supprimer"
                                        >
                                            <Trash2 />
                                        </Button>
                                    </div>
                                ))}
                            </div>
                        )}

                        {tab === 'versions' && (
                            <div className="flex-1 space-y-3 overflow-y-auto p-4">
                                {!conversation?.versions.length ? (
                                    <p className="py-8 text-center text-sm text-muted-foreground">
                                        Les versions apparaissent après la
                                        première génération ou modification
                                        acceptée.
                                    </p>
                                ) : (
                                    conversation?.versions.map((version) => (
                                        <div
                                            key={version.id}
                                            className="space-y-2 rounded-lg border p-3"
                                        >
                                            <div className="flex items-start justify-between gap-3">
                                                <div>
                                                    <div className="font-medium">
                                                        V
                                                        {version.version_number}
                                                    </div>
                                                    <div className="text-sm text-muted-foreground">
                                                        {version.description}
                                                    </div>
                                                </div>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        void restoreVersion(
                                                            version.id,
                                                        )
                                                    }
                                                >
                                                    <RotateCcw />
                                                    Restaurer
                                                </Button>
                                            </div>
                                        </div>
                                    ))
                                )}
                            </div>
                        )}
                    </CardContent>
                </Card>
            )}
        </>
    );
}
