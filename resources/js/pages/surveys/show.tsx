import 'survey-core/i18n/french';

import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Check,
    Clipboard,
    ExternalLink,
    Palette,
    Pencil,
    Plus,
    QrCode,
    RefreshCw,
    Search,
    Send,
    Copy,
    ShieldCheck,
    Trash2,
    X,
} from 'lucide-react';
import { QRCodeSVG } from 'qrcode.react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { Model } from 'survey-core';
import { Survey as SurveyRenderer } from 'survey-react-ui';
import AlertError from '@/components/alert-error';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import AccessSettings from '@/components/surveys/access-settings';
import {
    surveyDescription,
    surveyQuestionCount,
    surveyTheme,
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
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type {
    Paginated,
    Survey as SurveyRecord,
    SurveyParticipant,
    SurveySubmission,
    SurveyTab,
    SurveyValue,
} from '@/types';

type Props = {
    survey: SurveyRecord;
    responses: Paginated<SurveySubmission>;
    activeTab: SurveyTab;
    responseSearch: string;
};

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString() : '—';
}

function paginationLabel(label: string): string {
    return label.replace('&laquo;', '«').replace('&raquo;', '»');
}

function AnswerValue({ value }: { value: SurveyValue }) {
    if (value === null || value === undefined || value === '') return '—';
    if (typeof value === 'boolean') return value ? 'Oui' : 'Non';
    if (Array.isArray(value)) {
        return value
            .map((item) =>
                item !== null && typeof item === 'object'
                    ? JSON.stringify(item)
                    : String(item ?? ''),
            )
            .join(', ');
    }
    if (typeof value === 'object') return JSON.stringify(value);
    return String(value);
}

export default function SurveyShow({
    survey,
    responses,
    activeTab: initialTab,
    responseSearch: initialResponseSearch,
}: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [activeTab, setActiveTab] = useState<SurveyTab>(initialTab);
    const [responseSearch, setResponseSearch] = useState(initialResponseSearch);
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [participantToEdit, setParticipantToEdit] =
        useState<SurveyParticipant | null>(null);
    const [participantToDelete, setParticipantToDelete] =
        useState<SurveyParticipant | null>(null);
    const [selectedParticipants, setSelectedParticipants] = useState<string[]>([]);
    const [sendingInvitations, setSendingInvitations] = useState(false);
    const [model] = useState(() => {
        const surveyModel = new Model(survey.data);
        const theme = surveyTheme(survey.data);
        if (theme) surveyModel.applyTheme(theme);
        surveyModel.locale = 'fr';
        surveyModel.mode = 'display';

        return surveyModel;
    });
    const title = surveyTitle(survey.data);
    const questionCount = surveyQuestionCount(survey.data);
    const participants = survey.participants ?? [];

    const publish = () => {
        router.post(
            `/surveys/${survey.id}/publish`,
            { is_published: !survey.is_published },
            { preserveScroll: true },
        );
    };

    const copy = async (value: string, label = 'Lien') => {
        try {
            await navigator.clipboard.writeText(value);
            toast.success(`${label} copié dans le presse-papiers.`);
        } catch {
            toast.error('Impossible de copier. Vérifiez les permissions du navigateur.');
        }
    };

    const sendInvitations = () => {
        if (!survey.is_published) {
            toast.error('Publiez le survey avant d’envoyer les invitations.');
            return;
        }
        if (selectedParticipants.length === 0 || sendingInvitations) return;

        setSendingInvitations(true);
        router.post(
            `/surveys/${survey.id}/participants/send-invitations`,
            { participant_ids: selectedParticipants },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Les invitations ont été envoyées.');
                    setSelectedParticipants([]);
                },
                onError: (formErrors) => {
                    toast.error(Object.values(formErrors)[0] ?? 'Échec de l’envoi des invitations.');
                },
                onFinish: () => setSendingInvitations(false),
            },
        );
    };

    const toggleParticipant = (id: string, checked: boolean) => {
        setSelectedParticipants((current) =>
            checked ? [...current, id] : current.filter((item) => item !== id),
        );
    };

    const submitResponseSearch = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            `/surveys/${survey.id}`,
            { tab: 'responses', response_search: responseSearch },
            { preserveState: true, replace: true },
        );
    };

    const clearResponseSearch = () => {
        setResponseSearch('');
        router.get(
            `/surveys/${survey.id}`,
            { tab: 'responses' },
            { preserveState: true, replace: true },
        );
    };

    const selectTab = (tab: SurveyTab) => {
        const url = new URL(window.location.href);
        url.searchParams.set('tab', tab);
        window.history.replaceState({}, '', url);
        setActiveTab(tab);
    };

    return (
        <>
            <Head title={title} />

            <div className="space-y-4 p-4">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div className="flex items-start gap-3">
                        <Button variant="outline" size="icon" asChild>
                            <Link
                                href="/surveys"
                                aria-label="Retour aux surveys"
                            >
                                <ArrowLeft />
                            </Link>
                        </Button>
                        <Heading
                            title={title}
                            description={
                                surveyDescription(survey.data) ||
                                'Aperçu interactif du questionnaire.'
                            }
                        />
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild>
                            <Link href={`/surveys/${survey.id}/designer`}>
                                <Palette />
                                Designer
                            </Link>
                        </Button>
                        <Button
                            variant={
                                survey.is_published ? 'outline' : 'default'
                            }
                            onClick={publish}
                        >
                            <Send />
                            {survey.is_published ? 'Dépublier' : 'Publier'}
                        </Button>
                        <Button
                            variant="destructive"
                            onClick={() => setDeleteOpen(true)}
                        >
                            <Trash2 />
                            Supprimer
                        </Button>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <Badge variant="secondary">
                        {questionCount} question
                        {questionCount > 1 ? 's' : ''}
                    </Badge>
                    <Badge
                        variant={
                            survey.access_mode === 'protected'
                                ? 'default'
                                : 'outline'
                        }
                    >
                        <ShieldCheck />
                        {survey.access_mode === 'protected'
                            ? 'Accès protégé'
                            : 'Accès public'}
                    </Badge>
                    <Badge
                        variant={survey.is_published ? 'default' : 'secondary'}
                    >
                        {survey.is_published ? 'Publié' : 'Brouillon'}
                    </Badge>
                </div>

                {Object.values(errors ?? {}).length > 0 && (
                    <AlertError
                        title="Action impossible"
                        errors={Object.values(errors)}
                    />
                )}

                {survey.is_published && survey.share_url && (
                    <Card className="py-4">
                        <CardContent className="flex flex-col gap-3 sm:flex-row sm:items-center">
                            <div className="min-w-0 flex-1">
                                <p className="font-medium">Lien de partage</p>
                                <p className="truncate text-sm text-muted-foreground">
                                    {survey.share_url}
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    variant="outline"
                                    onClick={() => void copy(survey.share_url!, 'Lien de partage')}
                                >
                                    <Clipboard />
                                    Copier
                                </Button>
                                <Dialog>
                                    <DialogTrigger asChild>
                                        <Button variant="outline">
                                            <QrCode />
                                            QR code
                                        </Button>
                                    </DialogTrigger>
                                    <DialogContent>
                                        <DialogHeader>
                                            <DialogTitle>
                                                QR code du survey
                                            </DialogTitle>
                                            <DialogDescription>
                                                Scannez ce code pour ouvrir le
                                                lien de partage.
                                                {survey.access_mode ===
                                                    'protected' &&
                                                    ' Un code participant reste nécessaire pour répondre.'}
                                            </DialogDescription>
                                        </DialogHeader>
                                        <div className="flex justify-center">
                                            <QRCodeSVG
                                                value={survey.share_url}
                                                size={200}
                                                marginSize={4}
                                                title="QR code du lien de partage"
                                                className="rounded-lg bg-white"
                                            />
                                        </div>
                                    </DialogContent>
                                </Dialog>
                                <Button asChild>
                                    <a
                                        href={survey.share_url}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <ExternalLink />
                                        Ouvrir
                                    </a>
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}

                <div className="border-b">
                    <nav
                        className="flex gap-1 overflow-x-auto"
                        aria-label="Sections du survey"
                    >
                        {(
                            [
                                ['responses', 'Réponses'],
                                ['participants', 'Participants autorisés'],
                                ['preview', 'Aperçu'],
                            ] as const
                        ).map(([tab, label]) => (
                            <button
                                key={tab}
                                type="button"
                                onClick={() => selectTab(tab)}
                                className={`border-b-2 px-4 py-2 text-sm font-medium whitespace-nowrap transition-colors ${
                                    activeTab === tab
                                        ? 'border-primary text-foreground'
                                        : 'border-transparent text-muted-foreground hover:text-foreground'
                                }`}
                                aria-current={
                                    activeTab === tab ? 'page' : undefined
                                }
                            >
                                {label}
                                {tab === 'responses' && (
                                    <span className="ml-2 rounded-full bg-muted px-2 py-0.5 text-xs">
                                        {responses.total}
                                    </span>
                                )}
                                {tab === 'participants' && (
                                    <span className="ml-2 rounded-full bg-muted px-2 py-0.5 text-xs">
                                        {participants.length}
                                    </span>
                                )}
                            </button>
                        ))}
                    </nav>
                </div>

                {activeTab === 'responses' && (
                    <Card>
                        <CardHeader>
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <CardTitle>Réponses</CardTitle>
                                    <CardDescription>
                                        {responses.total} réponse
                                        {responses.total > 1 ? 's' : ''} reçue
                                        {responses.total > 1 ? 's' : ''}.
                                    </CardDescription>
                                </div>
                                <form
                                    onSubmit={submitResponseSearch}
                                    className="flex w-full gap-2 sm:max-w-md"
                                >
                                    <Input
                                        value={responseSearch}
                                        onChange={(event) =>
                                            setResponseSearch(
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Rechercher un participant"
                                        aria-label="Rechercher une réponse"
                                    />
                                    <Button type="submit" size="icon">
                                        <Search />
                                        <span className="sr-only">
                                            Rechercher
                                        </span>
                                    </Button>
                                    {initialResponseSearch && (
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="outline"
                                            onClick={clearResponseSearch}
                                            aria-label="Effacer la recherche"
                                        >
                                            <X />
                                        </Button>
                                    )}
                                </form>
                            </div>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {responses.data.length === 0 ? (
                                <div className="rounded-md border border-dashed p-8 text-center text-sm text-muted-foreground">
                                    {initialResponseSearch
                                        ? 'Aucune réponse ne correspond à cette recherche.'
                                        : 'Aucune réponse reçue pour le moment.'}
                                </div>
                            ) : (
                                responses.data.map((submission, index) => (
                                    <div
                                        key={submission.id}
                                        className="rounded-lg border p-4"
                                    >
                                        <div className="mb-4 flex flex-wrap items-start justify-between gap-2">
                                            <div>
                                                <p className="font-medium">
                                                    {submission.participant
                                                        ?.name ??
                                                        'Participant public'}
                                                </p>
                                                <p className="text-sm text-muted-foreground">
                                                    {submission.participant
                                                        ?.email ??
                                                        'Aucun compte requis'}
                                                </p>
                                            </div>
                                            <div className="text-right">
                                                <p className="text-xs text-muted-foreground">
                                                    Réponse #
                                                    {responses.total -
                                                        ((responses.from ?? 1) -
                                                            1) -
                                                        index}
                                                </p>
                                                <p className="text-sm text-muted-foreground">
                                                    {formatDate(
                                                        submission.created_at,
                                                    )}
                                                </p>
                                            </div>
                                        </div>
                                        <dl className="grid gap-3 sm:grid-cols-2">
                                            {Object.entries(
                                                submission.answers,
                                            ).map(([question, value]) => (
                                                <div key={question}>
                                                    <dt className="text-xs font-medium text-muted-foreground uppercase">
                                                        {question}
                                                    </dt>
                                                    <dd className="mt-1 text-sm">
                                                        <AnswerValue
                                                            value={value}
                                                        />
                                                    </dd>
                                                </div>
                                            ))}
                                        </dl>
                                    </div>
                                ))
                            )}

                            {responses.last_page > 1 && (
                                <div className="flex flex-col gap-3 pt-2 sm:flex-row sm:items-center sm:justify-between">
                                    <p className="text-sm text-muted-foreground">
                                        {responses.from}-{responses.to} sur{' '}
                                        {responses.total} réponses
                                    </p>
                                    <div className="flex flex-wrap gap-1">
                                        {responses.links.map((link, index) => (
                                            <Button
                                                key={`${link.label}-${index}`}
                                                asChild={link.url !== null}
                                                variant={
                                                    link.active
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                size="sm"
                                                disabled={link.url === null}
                                            >
                                                {link.url ? (
                                                    <Link
                                                        href={link.url}
                                                        preserveState
                                                        preserveScroll
                                                    >
                                                        {paginationLabel(
                                                            link.label,
                                                        )}
                                                    </Link>
                                                ) : (
                                                    <span>
                                                        {paginationLabel(
                                                            link.label,
                                                        )}
                                                    </span>
                                                )}
                                            </Button>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                {activeTab === 'participants' && (
                    <div className="space-y-4">
                        <AccessSettings survey={survey} />
                        <Card className="gap-4 py-4">
                            <CardHeader className="gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div>
                                    <CardTitle>
                                        Participants autorisés
                                    </CardTitle>
                                    <CardDescription>
                                        {survey.access_mode === 'public'
                                            ? 'Le survey est public : les codes seront nécessaires uniquement en mode protégé.'
                                            : 'Seuls les participants ajoutés peuvent répondre avec leur code.'}
                                    </CardDescription>
                                </div>
                                {participants.length > 0 && (
                                    <BulkParticipantDialog
                                        surveyId={survey.id}
                                    />
                                )}
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {participants.length > 0 && (
                                    <div className="flex flex-col gap-2 rounded-lg border bg-muted/20 p-3 sm:flex-row sm:items-center sm:justify-between">
                                        <div className="flex items-center gap-2 text-sm">
                                            <span className="font-medium">{selectedParticipants.length} sélectionné(s)</span>
                                            {!survey.is_published && (
                                                <span className="text-xs text-muted-foreground">Publication requise pour envoyer les invitations.</span>
                                            )}
                                        </div>
                                        <Button
                                            type="button"
                                            size="sm"
                                            onClick={sendInvitations}
                                            disabled={!survey.is_published || selectedParticipants.length === 0 || sendingInvitations}
                                        >
                                            <Send />
                                            {sendingInvitations ? 'Envoi...' : 'Envoyer les invitations'}
                                        </Button>
                                    </div>
                                )}
                                {participants.length === 0 ? (
                                    <div className="flex flex-col items-center gap-3 rounded-md border border-dashed p-5 text-center">
                                        <div>
                                            <p className="font-medium">
                                                Aucun participant ajouté
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {survey.access_mode ===
                                                'protected'
                                                    ? 'Ajoutez au moins un participant pour publier ce survey protégé.'
                                                    : 'Ajoutez des participants pour préparer un accès protégé. Le survey reste ouvert à tous en mode public.'}
                                            </p>
                                        </div>
                                        <BulkParticipantDialog
                                            surveyId={survey.id}
                                        />
                                    </div>
                                ) : (
                                    <div className="overflow-x-auto rounded-md border">
                                        <table className="w-full min-w-[760px] text-sm">
                                            <thead className="bg-muted/50 text-left">
                                                <tr>
                                                    <th className="w-10 px-3 py-3">
                                                        <input
                                                            type="checkbox"
                                                            aria-label="Sélectionner tous les participants"
                                                            checked={participants.length > 0 && selectedParticipants.length === participants.length}
                                                            onChange={(event) => setSelectedParticipants(event.target.checked ? participants.map((p) => p.id) : [])}
                                                        />
                                                    </th>
                                                    <th className="px-4 py-3 font-medium">
                                                        Participant
                                                    </th>
                                                    <th className="px-4 py-3 font-medium">
                                                        Code d’accès
                                                    </th>
                                                    <th className="px-4 py-3 font-medium">
                                                        Expiration
                                                    </th>
                                                    <th className="px-4 py-3 font-medium">
                                                        Statut
                                                    </th>
                                                    <th className="px-4 py-3 text-right font-medium">
                                                        Actions
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {participants.map(
                                                    (participant) => (
                                                        <tr
                                                            key={participant.id}
                                                        >
                                                            <td className="px-3 py-3">
                                                                <input
                                                                    type="checkbox"
                                                                    aria-label={`Sélectionner ${participant.name}`}
                                                                    checked={selectedParticipants.includes(participant.id)}
                                                                    onChange={(event) => toggleParticipant(participant.id, event.target.checked)}
                                                                />
                                                            </td>
                                                            <td className="px-4 py-3">
                                                                <p className="font-medium">
                                                                    {
                                                                        participant.name
                                                                    }
                                                                </p>
                                                                <p className="text-muted-foreground">
                                                                    {
                                                                        participant.email
                                                                    }
                                                                </p>
                                                            </td>
                                                            <td className="px-4 py-3">
                                                                <div className="flex items-center gap-2">
                                                                    <code className="rounded bg-muted px-2 py-1 font-mono text-xs">{participant.access_code}</code>
                                                                    <Button
                                                                        type="button"
                                                                        variant="ghost"
                                                                        size="icon"
                                                                        className="size-8"
                                                                        onClick={() => void copy(participant.access_code, 'Code d’accès')}
                                                                        aria-label={`Copier le code de ${participant.name}`}
                                                                        title="Copier le code"
                                                                    >
                                                                        <Copy className="size-4" />
                                                                    </Button>
                                                                </div>
                                                            </td>
                                                            <td className="px-4 py-3 text-muted-foreground">
                                                                {formatDate(
                                                                    participant.expires_at,
                                                                )}
                                                            </td>
                                                            <td className="px-4 py-3">
                                                                <ParticipantStatus
                                                                    participant={
                                                                        participant
                                                                    }
                                                                />
                                                            </td>
                                                            <td className="px-4 py-3">
                                                                <div className="flex justify-end gap-1">
                                                                    <Button
                                                                        type="button"
                                                                        variant="ghost"
                                                                        size="icon"
                                                                        onClick={() =>
                                                                            setParticipantToEdit(
                                                                                participant,
                                                                            )
                                                                        }
                                                                        aria-label={`Modifier ${participant.name}`}
                                                                    >
                                                                        <Pencil />
                                                                    </Button>
                                                                    <Button
                                                                        type="button"
                                                                        variant="ghost"
                                                                        size="icon"
                                                                        onClick={() =>
                                                                            router.post(
                                                                                `/surveys/${survey.id}/participants/${participant.id}/regenerate-code`,
                                                                                {},
                                                                                {
                                                                                    preserveScroll: true,
                                                                                },
                                                                            )
                                                                        }
                                                                        aria-label={`Régénérer le code de ${participant.name}`}
                                                                    >
                                                                        <RefreshCw />
                                                                    </Button>
                                                                    <Button
                                                                        type="button"
                                                                        variant="ghost"
                                                                        size="icon"
                                                                        onClick={() =>
                                                                            setParticipantToDelete(
                                                                                participant,
                                                                            )
                                                                        }
                                                                        aria-label={`Supprimer ${participant.name}`}
                                                                    >
                                                                        <Trash2 className="text-destructive" />
                                                                    </Button>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    ),
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                )}

                {activeTab === 'preview' && (
                    <Card className="overflow-hidden py-0">
                        <SurveyRenderer model={model} />
                    </Card>
                )}
            </div>

            {participantToEdit && (
                <EditParticipantDialog
                    surveyId={survey.id}
                    participant={participantToEdit}
                    onClose={() => setParticipantToEdit(null)}
                />
            )}

            <Dialog
                open={participantToDelete !== null}
                onOpenChange={(open) => !open && setParticipantToDelete(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Supprimer ce participant ?</DialogTitle>
                        <DialogDescription>
                            Son code d’accès sera immédiatement invalidé.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setParticipantToDelete(null)}
                        >
                            Annuler
                        </Button>
                        <Button
                            variant="destructive"
                            onClick={() => {
                                if (!participantToDelete) return;
                                router.delete(
                                    `/surveys/${survey.id}/participants/${participantToDelete.id}`,
                                    {
                                        preserveScroll: true,
                                        onFinish: () =>
                                            setParticipantToDelete(null),
                                    },
                                );
                            }}
                        >
                            Supprimer
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={deleteOpen} onOpenChange={setDeleteOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Supprimer ce survey ?</DialogTitle>
                        <DialogDescription>
                            Cette action supprimera définitivement « {title} ».
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setDeleteOpen(false)}
                        >
                            Annuler
                        </Button>
                        <Button
                            variant="destructive"
                            onClick={() =>
                                router.delete(`/surveys/${survey.id}`)
                            }
                        >
                            Supprimer
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function ParticipantStatus({
    participant,
}: {
    participant: SurveyParticipant;
}) {
    const isExpired =
        participant.expires_at !== null &&
        new Date(participant.expires_at).getTime() < Date.now();
    if (isExpired) return <Badge variant="destructive">Expiré</Badge>;
    if (participant.used_at) return <Badge variant="secondary">Utilisé</Badge>;
    return <Badge variant="default">Disponible</Badge>;
}

type ParticipantRow = {
    name: string;
    email: string;
    expires_at: string;
};

function BulkParticipantDialog({ surveyId }: { surveyId: string }) {
    const [open, setOpen] = useState(false);
    const emptyParticipant = (): ParticipantRow => ({
        name: '',
        email: '',
        expires_at: '',
    });
    const form = useForm<{ participants: ParticipantRow[] }>({
        participants: [emptyParticipant()],
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`/surveys/${surveyId}/participants`, {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.setData('participants', [emptyParticipant()]);
            },
        });
    };

    const updateParticipant = (
        index: number,
        field: keyof ParticipantRow,
        value: string,
    ) => {
        form.setData(
            'participants',
            form.data.participants.map((participant, participantIndex) =>
                participantIndex === index
                    ? { ...participant, [field]: value }
                    : participant,
            ),
        );
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <Button type="button" onClick={() => setOpen(true)}>
                <Plus />
                Ajouter des participants
            </Button>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <form onSubmit={submit} className="space-y-5">
                    <DialogHeader>
                        <DialogTitle>Ajouter des participants</DialogTitle>
                        <DialogDescription>
                            Un code unique sera généré pour chaque participant.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="space-y-3">
                        {form.data.participants.map((participant, index) => (
                            <div
                                key={index}
                                className="grid gap-3 rounded-lg border p-4 md:grid-cols-[1fr_1fr_1fr_auto]"
                            >
                                <div className="grid gap-2">
                                    <Label
                                        htmlFor={`participant-name-${index}`}
                                    >
                                        Nom complet
                                    </Label>
                                    <Input
                                        id={`participant-name-${index}`}
                                        value={participant.name}
                                        onChange={(event) =>
                                            updateParticipant(
                                                index,
                                                'name',
                                                event.target.value,
                                            )
                                        }
                                        required
                                    />
                                    <InputError
                                        message={
                                            form.errors[
                                                `participants.${index}.name`
                                            ]
                                        }
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label
                                        htmlFor={`participant-email-${index}`}
                                    >
                                        Adresse email
                                    </Label>
                                    <Input
                                        id={`participant-email-${index}`}
                                        type="email"
                                        value={participant.email}
                                        onChange={(event) =>
                                            updateParticipant(
                                                index,
                                                'email',
                                                event.target.value,
                                            )
                                        }
                                        required
                                    />
                                    <InputError
                                        message={
                                            form.errors[
                                                `participants.${index}.email`
                                            ]
                                        }
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label
                                        htmlFor={`participant-expiry-${index}`}
                                    >
                                        Expiration
                                    </Label>
                                    <Input
                                        id={`participant-expiry-${index}`}
                                        type="datetime-local"
                                        value={participant.expires_at}
                                        onChange={(event) =>
                                            updateParticipant(
                                                index,
                                                'expires_at',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={
                                            form.errors[
                                                `participants.${index}.expires_at`
                                            ]
                                        }
                                    />
                                </div>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="self-center"
                                    disabled={
                                        form.data.participants.length === 1
                                    }
                                    onClick={() =>
                                        form.setData(
                                            'participants',
                                            form.data.participants.filter(
                                                (_, participantIndex) =>
                                                    participantIndex !== index,
                                            ),
                                        )
                                    }
                                    aria-label={`Supprimer la ligne ${index + 1}`}
                                >
                                    <Trash2 />
                                </Button>
                            </div>
                        ))}
                    </div>

                    <InputError message={form.errors.participants} />

                    <Button
                        type="button"
                        variant="outline"
                        onClick={() =>
                            form.setData('participants', [
                                ...form.data.participants,
                                emptyParticipant(),
                            ])
                        }
                    >
                        <Plus />
                        Ajouter une ligne
                    </Button>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Annuler
                        </Button>
                        <Button disabled={form.processing}>
                            <Check />
                            Ajouter {form.data.participants.length} participant
                            {form.data.participants.length > 1 ? 's' : ''}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function EditParticipantDialog({
    surveyId,
    participant,
    onClose,
}: {
    surveyId: string;
    participant: SurveyParticipant;
    onClose: () => void;
}) {
    const [open, setOpen] = useState(true);
    const form = useForm({
        name: participant.name,
        email: participant.email,
        expires_at: participant.expires_at?.slice(0, 16) ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(`/surveys/${surveyId}/participants/${participant.id}`, {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                setOpen(nextOpen);
                if (!nextOpen) onClose();
            }}
        >
            <DialogContent>
                <form onSubmit={submit} className="space-y-5">
                    <DialogHeader>
                        <DialogTitle>Modifier le participant</DialogTitle>
                        <DialogDescription>
                            Le code d’accès existant reste inchangé.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="edit-participant-name">
                            Nom complet
                        </Label>
                        <Input
                            id="edit-participant-name"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="edit-participant-email">
                            Adresse email
                        </Label>
                        <Input
                            id="edit-participant-email"
                            type="email"
                            value={form.data.email}
                            onChange={(event) =>
                                form.setData('email', event.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.email} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="edit-participant-expiry">
                            Expiration
                        </Label>
                        <Input
                            id="edit-participant-expiry"
                            type="datetime-local"
                            value={form.data.expires_at}
                            onChange={(event) =>
                                form.setData('expires_at', event.target.value)
                            }
                        />
                        <InputError message={form.errors.expires_at} />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            Annuler
                        </Button>
                        <Button disabled={form.processing}>
                            <Check />
                            Enregistrer
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

SurveyShow.layout = {
    breadcrumbs: [
        { title: 'Surveys', href: '/surveys' },
        { title: 'Détails', href: '#' },
    ],
};
