import { Link, usePage } from '@inertiajs/react';
import { dashboard, login } from '@/routes';
import { register } from '@/routes';
import {
    ArrowRight,
    Zap,
    Users,
    BarChart3,
    CheckCircle2,
    Clock,
    Shield,
    Sparkles,
    Target,
    GraduationCap,
    Building2,
    Award,
    TrendingUp,
    Lock,
    Share2,
    FileEdit,
} from 'lucide-react';

export default function Welcome() {
    const { auth } = usePage().props;

    return (
        <>
            <div className="min-h-screen bg-background text-foreground">
                <header className="h-16 border-b border-border bg-background/80 backdrop-blur">
                    <div className="mx-auto flex h-full max-w-6xl items-center justify-between px-6">
                        <Link href="/" className="flex items-center gap-2">
                            <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-primary">
                                <span className="text-lg font-bold text-primary-foreground">
                                    Q
                                </span>
                            </div>
                            <span className="text-lg font-semibold">Maker</span>
                        </Link>
                        <nav className="flex items-center gap-3 text-sm">
                            {auth.user ? (
                                <Link
                                    href={dashboard()}
                                    className="inline-block rounded-sm border border-border px-5 py-1.5 text-sm leading-normal text-foreground transition-colors hover:bg-muted"
                                >
                                    Dashboard
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href={login()}
                                        className="inline-block rounded-sm border border-transparent px-5 py-1.5 text-sm leading-normal text-foreground transition-colors hover:bg-muted"
                                    >
                                        Log in
                                    </Link>
                                    <Link
                                        href={register()}
                                        className="inline-block rounded-sm border border-border px-5 py-1.5 text-sm leading-normal text-foreground transition-colors hover:bg-muted"
                                    >
                                        Register
                                    </Link>
                                </>
                            )}
                        </nav>
                    </div>
                </header>
                <main>
                    {/* Hero Section */}
                    <section className="flex min-h-[calc(100vh-80px)] flex-col items-center justify-center px-6 text-center">
                        <div className="max-w-4xl">
                            <div className="mt-6 mb-6 inline-flex items-center gap-2 rounded-full border border-border bg-muted px-4 py-2">
                                <Sparkles className="h-4 w-4 text-primary" />
                                <span className="text-sm font-medium text-foreground">
                                    Propulsé par l'Intelligence Artificielle
                                </span>
                            </div>

                            <h1 className="mb-6 bg-gradient-to-r from-foreground to-foreground/60 bg-clip-text text-5xl leading-tight font-bold text-transparent md:text-7xl">
                                La Plateforme de Quiz
                                <br />
                                Nouvelle Génération
                            </h1>

                            <p className="mx-auto mb-4 max-w-3xl text-xl text-muted-foreground md:text-2xl">
                                Transformez vos idées en quiz interactifs en
                                quelques secondes. L'IA génère les questions,
                                vous récoltez les insights.
                            </p>

                            <p className="mx-auto mb-10 max-w-2xl text-lg text-muted-foreground">
                                Parfait pour les formateurs, enseignants,
                                recruteurs et équipes qui veulent évaluer
                                efficacement et professionnellement.
                            </p>

                            <div className="mb-12 flex flex-col items-center justify-center gap-4 sm:flex-row">
                                <Link
                                    href="/auth/register"
                                    className="flex w-full items-center justify-center gap-2 rounded-lg bg-primary px-8 py-4 text-lg font-semibold text-primary-foreground shadow-lg transition-all hover:bg-primary/90 hover:shadow-xl sm:w-auto"
                                >
                                    Démarrer Gratuitement
                                    <ArrowRight className="h-5 w-5" />
                                </Link>
                                <Link
                                    href="/auth/login"
                                    className="rounded-lg border-2 border-border px-8 py-4 text-lg font-semibold text-foreground transition-all hover:border-foreground/30 hover:bg-muted"
                                >
                                    Se Connecter
                                </Link>
                            </div>

                            {/* Social Proof */}
                            <div className="flex flex-wrap items-center justify-center gap-8 border-t border-border pt-8 text-sm text-muted-foreground">
                                <div className="flex items-center gap-2">
                                    <CheckCircle2 className="h-5 w-5 text-primary" />
                                    <span>Aucune carte bancaire requise</span>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Clock className="h-5 w-5 text-primary" />
                                    <span>Configuration en 2 minutes</span>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Shield className="h-5 w-5 text-primary" />
                                    <span>Données sécurisées</span>
                                </div>
                            </div>
                        </div>
                    </section>

                    {/* Features Section */}
                    <section className="bg-card px-6 py-20">
                        <div className="mx-auto max-w-7xl">
                            <div className="mb-16 text-center">
                                <h2 className="mb-4 text-4xl font-bold text-foreground md:text-5xl">
                                    Tout ce dont vous avez besoin
                                </h2>
                                <p className="mx-auto max-w-2xl text-xl text-muted-foreground">
                                    Une solution complète pour créer, partager
                                    et analyser vos quiz professionnels
                                </p>
                            </div>

                            <div className="grid gap-8 md:grid-cols-3">
                                <div className="rounded-xl border border-border bg-gradient-to-br from-muted to-background p-8 shadow-sm transition-all hover:border-border hover:shadow-lg">
                                    <div className="mb-6 flex h-14 w-14 items-center justify-center rounded-xl bg-primary">
                                        <Zap className="h-7 w-7 text-primary-foreground" />
                                    </div>
                                    <h3 className="mb-3 text-2xl font-bold text-foreground">
                                        Génération IA Instantanée
                                    </h3>
                                    <p className="mb-4 leading-relaxed text-muted-foreground">
                                        Notre IA crée des questions pertinentes
                                        et variées en quelques secondes.
                                        Fournissez un sujet, obtenez un quiz
                                        complet.
                                    </p>
                                    <ul className="space-y-2 text-sm text-muted-foreground">
                                        <li className="flex items-start gap-2">
                                            <CheckCircle2 className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>
                                                Questions adaptées au niveau
                                            </span>
                                        </li>
                                        <li className="flex items-start gap-2">
                                            <CheckCircle2 className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>
                                                Formats variés (QCM, vrai/faux)
                                            </span>
                                        </li>
                                        <li className="flex items-start gap-2">
                                            <CheckCircle2 className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>
                                                Personnalisation complète
                                            </span>
                                        </li>
                                    </ul>
                                </div>

                                <div className="rounded-xl border border-border bg-gradient-to-br from-muted to-card p-8 shadow-sm transition-all hover:border-foreground/30 hover:shadow-lg">
                                    <div className="mb-6 flex h-14 w-14 items-center justify-center rounded-xl bg-primary">
                                        <Users className="h-7 w-7 text-primary-foreground" />
                                    </div>
                                    <h3 className="mb-3 text-2xl font-bold text-foreground">
                                        Partage Simplifié
                                    </h3>
                                    <p className="mb-4 leading-relaxed text-muted-foreground">
                                        Diffusez vos quiz en un clic avec des
                                        liens sécurisés. Aucune inscription
                                        requise pour les participants.
                                    </p>
                                    <ul className="space-y-2 text-sm text-muted-foreground">
                                        <li className="flex items-start gap-2">
                                            <CheckCircle2 className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>
                                                Liens uniques et sécurisés
                                            </span>
                                        </li>
                                        <li className="flex items-start gap-2">
                                            <CheckCircle2 className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>
                                                Accès sans authentification
                                            </span>
                                        </li>
                                        <li className="flex items-start gap-2">
                                            <CheckCircle2 className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>
                                                Responsive sur tous appareils
                                            </span>
                                        </li>
                                    </ul>
                                </div>

                                <div className="rounded-xl border border-border bg-gradient-to-br from-muted to-card p-8 shadow-sm transition-all hover:border-foreground/30 hover:shadow-lg">
                                    <div className="mb-6 flex h-14 w-14 items-center justify-center rounded-xl bg-primary">
                                        <BarChart3 className="h-7 w-7 text-primary-foreground" />
                                    </div>
                                    <h3 className="mb-3 text-2xl font-bold text-foreground">
                                        Analytics Temps Réel
                                    </h3>
                                    <p className="mb-4 leading-relaxed text-muted-foreground">
                                        Suivez les performances et identifiez
                                        les tendances avec des tableaux de bord
                                        intuitifs et des statistiques
                                        détaillées.
                                    </p>
                                    <ul className="space-y-2 text-sm text-muted-foreground">
                                        <li className="flex items-start gap-2">
                                            <CheckCircle2 className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>
                                                Taux de réussite par question
                                            </span>
                                        </li>
                                        <li className="flex items-start gap-2">
                                            <CheckCircle2 className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>Statistiques détaillées</span>
                                        </li>
                                        <li className="flex items-start gap-2">
                                            <CheckCircle2 className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>Export des résultats</span>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </section>

                    {/* How it Works Section */}
                    <section className="bg-gradient-to-br from-muted to-background px-6 py-20">
                        <div className="mx-auto max-w-7xl">
                            <div className="mb-16 text-center">
                                <h2 className="mb-4 text-4xl font-bold text-foreground md:text-5xl">
                                    Simple. Rapide. Efficace.
                                </h2>
                                <p className="mx-auto max-w-2xl text-xl text-muted-foreground">
                                    Créez votre premier quiz professionnel en 4
                                    étapes
                                </p>
                            </div>

                            <div className="grid gap-8 md:grid-cols-4">
                                <div className="relative h-full">
                                    <div className="h-full rounded-xl border border-border bg-card p-8 shadow-sm transition-all hover:shadow-md">
                                        <FileEdit className="mb-4 h-10 w-10 text-primary" />
                                        <h3 className="mb-3 text-xl font-bold text-foreground">
                                            Définissez le sujet
                                        </h3>
                                        <p className="text-muted-foreground">
                                            Indiquez le thème et le niveau de
                                            difficulté de votre quiz
                                        </p>
                                    </div>
                                    <div className="absolute top-1/2 -right-4 hidden h-0.5 w-8 bg-border md:block"></div>
                                </div>

                                <div className="relative h-full">
                                    <div className="h-full rounded-xl border border-border bg-card p-8 shadow-sm transition-all hover:shadow-md">
                                        <Sparkles className="mb-4 h-10 w-10 text-primary" />
                                        <h3 className="mb-3 text-xl font-bold text-foreground">
                                            L'IA génère
                                        </h3>
                                        <p className="text-muted-foreground">
                                            Notre intelligence artificielle crée
                                            des questions pertinentes
                                            instantanément
                                        </p>
                                    </div>
                                    <div className="absolute top-1/2 -right-4 hidden h-0.5 w-8 bg-border md:block"></div>
                                </div>

                                <div className="relative h-full">
                                    <div className="h-full rounded-xl border border-border bg-card p-8 shadow-sm transition-all hover:shadow-md">
                                        <Share2 className="mb-4 h-10 w-10 text-primary" />
                                        <h3 className="mb-3 text-xl font-bold text-foreground">
                                            Partagez
                                        </h3>
                                        <p className="text-muted-foreground">
                                            Diffusez votre quiz via un lien
                                            sécurisé à vos participants
                                        </p>
                                    </div>
                                    <div className="absolute top-1/2 -right-4 hidden h-0.5 w-8 bg-border md:block"></div>
                                </div>

                                <div className="h-full">
                                    <div className="h-full rounded-xl border border-border bg-card p-8 shadow-sm transition-all hover:shadow-md">
                                        <TrendingUp className="mb-4 h-10 w-10 text-primary" />
                                        <h3 className="mb-3 text-xl font-bold text-foreground">
                                            Analysez
                                        </h3>
                                        <p className="text-muted-foreground">
                                            Consultez les résultats et les
                                            statistiques en temps réel
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>

                    {/* Use Cases Section */}
                    <section className="bg-card px-6 py-20">
                        <div className="mx-auto max-w-7xl">
                            <div className="mb-16 text-center">
                                <h2 className="mb-4 text-4xl font-bold text-foreground md:text-5xl">
                                    Pour tous vos besoins
                                </h2>
                                <p className="mx-auto max-w-2xl text-xl text-muted-foreground">
                                    Une solution adaptée à chaque contexte
                                    professionnel
                                </p>
                            </div>

                            <div className="grid gap-8 md:grid-cols-3">
                                <div className="rounded-xl border-2 border-border bg-card p-8 shadow-sm transition-all hover:border-foreground/30 hover:shadow-lg">
                                    <GraduationCap className="mb-4 h-12 w-12 text-primary" />
                                    <h3 className="mb-3 text-2xl font-bold text-foreground">
                                        Éducation & Formation
                                    </h3>
                                    <p className="mb-4 text-muted-foreground">
                                        Créez des évaluations pour vos
                                        étudiants, des tests de compréhension et
                                        des examens blancs.
                                    </p>
                                    <ul className="space-y-2 text-sm text-muted-foreground">
                                        <li className="flex items-start gap-2">
                                            <Target className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>
                                                Évaluations formatives et
                                                sommatives
                                            </span>
                                        </li>
                                        <li className="flex items-start gap-2">
                                            <Target className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>
                                                Révision et préparation aux
                                                examens
                                            </span>
                                        </li>
                                        <li className="flex items-start gap-2">
                                            <Target className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>
                                                Certification et validation des
                                                acquis
                                            </span>
                                        </li>
                                    </ul>
                                </div>

                                <div className="rounded-xl border-2 border-border bg-card p-8 shadow-sm transition-all hover:border-foreground/30 hover:shadow-lg">
                                    <Building2 className="mb-4 h-12 w-12 text-primary" />
                                    <h3 className="mb-3 text-2xl font-bold text-foreground">
                                        Entreprises & RH
                                    </h3>
                                    <p className="mb-4 text-muted-foreground">
                                        Évaluez les compétences des candidats,
                                        formez vos équipes et mesurez les
                                        connaissances.
                                    </p>
                                    <ul className="space-y-2 text-sm text-muted-foreground">
                                        <li className="flex items-start gap-2">
                                            <Target className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>
                                                Tests de recrutement et
                                                présélection
                                            </span>
                                        </li>
                                        <li className="flex items-start gap-2">
                                            <Target className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>Formation et onboarding</span>
                                        </li>
                                        <li className="flex items-start gap-2">
                                            <Target className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>
                                                Évaluation des compétences
                                                internes
                                            </span>
                                        </li>
                                    </ul>
                                </div>

                                <div className="rounded-xl border-2 border-border bg-card p-8 shadow-sm transition-all hover:border-foreground/30 hover:shadow-lg">
                                    <Award className="mb-4 h-12 w-12 text-primary" />
                                    <h3 className="mb-3 text-2xl font-bold text-foreground">
                                        Événements & Marketing
                                    </h3>
                                    <p className="mb-4 text-muted-foreground">
                                        Engagez votre audience avec des quiz
                                        interactifs lors de vos événements et
                                        campagnes.
                                    </p>
                                    <ul className="space-y-2 text-sm text-muted-foreground">
                                        <li className="flex items-start gap-2">
                                            <Target className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>
                                                Quiz d'engagement et
                                                gamification
                                            </span>
                                        </li>
                                        <li className="flex items-start gap-2">
                                            <Target className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>
                                                Collecte de leads qualifiés
                                            </span>
                                        </li>
                                        <li className="flex items-start gap-2">
                                            <Target className="mt-0.5 h-4 w-4 flex-shrink-0 text-primary" />
                                            <span>
                                                Sondages et études de marché
                                            </span>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </section>

                    {/* Benefits Section */}
                    <section className="bg-gradient-to-br from-muted to-background px-6 py-20">
                        <div className="mx-auto max-w-7xl">
                            <div className="mb-16 text-center">
                                <h2 className="mb-4 text-4xl font-bold text-foreground md:text-5xl">
                                    Pourquoi nous choisir ?
                                </h2>
                                <p className="mx-auto max-w-2xl text-xl text-muted-foreground">
                                    Des avantages concrets pour optimiser votre
                                    productivité
                                </p>
                            </div>

                            <div className="grid gap-8 md:grid-cols-2">
                                <div className="flex gap-4 rounded-xl border border-border bg-card p-6 shadow-sm transition-all hover:border-border">
                                    <div className="flex-shrink-0">
                                        <Clock className="h-8 w-8 text-primary" />
                                    </div>
                                    <div>
                                        <h3 className="mb-2 text-xl font-bold text-foreground">
                                            Gain de temps considérable
                                        </h3>
                                        <p className="text-muted-foreground">
                                            Plus besoin de passer des heures à
                                            rédiger des questions. L'IA fait le
                                            travail en quelques secondes, vous
                                            permettant de vous concentrer sur
                                            l'essentiel.
                                        </p>
                                    </div>
                                </div>

                                <div className="flex gap-4 rounded-xl border border-border bg-card p-6 shadow-sm transition-all hover:border-foreground/30">
                                    <div className="flex-shrink-0">
                                        <Shield className="h-8 w-8 text-primary" />
                                    </div>
                                    <div>
                                        <h3 className="mb-2 text-xl font-bold text-foreground">
                                            Qualité professionnelle
                                        </h3>
                                        <p className="text-muted-foreground">
                                            Des questions pertinentes, variées
                                            et adaptées au niveau souhaité.
                                            Chaque quiz reflète votre
                                            professionnalisme.
                                        </p>
                                    </div>
                                </div>

                                <div className="flex gap-4 rounded-xl border border-border bg-card p-6 shadow-sm transition-all hover:border-foreground/30">
                                    <div className="flex-shrink-0">
                                        <TrendingUp className="h-8 w-8 text-primary" />
                                    </div>
                                    <div>
                                        <h3 className="mb-2 text-xl font-bold text-foreground">
                                            Insights exploitables
                                        </h3>
                                        <p className="text-muted-foreground">
                                            Identifiez rapidement les points
                                            forts et les lacunes grâce à des
                                            analytics détaillés et visuels.
                                        </p>
                                    </div>
                                </div>

                                <div className="flex gap-4 rounded-xl border border-border bg-card p-6 shadow-sm transition-all hover:border-border">
                                    <div className="flex-shrink-0">
                                        <Zap className="h-8 w-8 text-primary" />
                                    </div>
                                    <div>
                                        <h3 className="mb-2 text-xl font-bold text-foreground">
                                            Simplicité d'utilisation
                                        </h3>
                                        <p className="text-muted-foreground">
                                            Interface intuitive, aucune
                                            formation nécessaire. Créez et
                                            partagez vos quiz en quelques clics.
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>

                    {/* Security & Trust Section */}
                    <section className="bg-card px-6 py-20">
                        <div className="mx-auto max-w-5xl">
                            <div className="mb-16 text-center">
                                <h2 className="mb-4 text-4xl font-bold text-foreground md:text-5xl">
                                    Sécurité et Confidentialité
                                </h2>
                                <p className="mx-auto max-w-2xl text-xl text-muted-foreground">
                                    Vos données et celles de vos participants
                                    sont protégées
                                </p>
                            </div>

                            <div className="grid gap-8 md:grid-cols-3">
                                <div className="p-6 text-center">
                                    <div className="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-muted">
                                        <Lock className="h-8 w-8 text-primary" />
                                    </div>
                                    <h3 className="mb-2 text-lg font-bold text-foreground">
                                        Données chiffrées
                                    </h3>
                                    <p className="text-sm text-muted-foreground">
                                        Toutes les données sont chiffrées en
                                        transit et au repos avec les standards
                                        industriels les plus élevés.
                                    </p>
                                </div>

                                <div className="p-6 text-center">
                                    <div className="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-muted">
                                        <Shield className="h-8 w-8 text-primary" />
                                    </div>
                                    <h3 className="mb-2 text-lg font-bold text-foreground">
                                        Conformité RGPD
                                    </h3>
                                    <p className="text-sm text-muted-foreground">
                                        Nous respectons scrupuleusement le RGPD
                                        et les réglementations internationales
                                        sur la protection des données.
                                    </p>
                                </div>

                                <div className="p-6 text-center">
                                    <div className="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-muted">
                                        <CheckCircle2 className="h-8 w-8 text-primary" />
                                    </div>
                                    <h3 className="mb-2 text-lg font-bold text-foreground">
                                        Fiabilité garantie
                                    </h3>
                                    <p className="text-sm text-muted-foreground">
                                        Infrastructure robuste avec des
                                        sauvegardes automatiques et une
                                        disponibilité maximale.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </section>

                    {/* CTA Section */}
                    <section className="bg-primary px-6 py-20 text-primary-foreground">
                        <div className="mx-auto max-w-4xl text-center">
                            <h2 className="mb-6 text-4xl font-bold md:text-5xl">
                                Prêt à créer votre premier quiz ?
                            </h2>
                            <p className="mb-8 text-xl text-primary-foreground/80 md:text-2xl">
                                Rejoignez les professionnels qui utilisent déjà
                                notre plateforme pour évaluer efficacement.
                            </p>
                            <p className="mb-10 text-lg text-primary-foreground/70">
                                Gratuit, sans engagement, configuration en 2
                                minutes
                            </p>

                            <div className="flex flex-col items-center justify-center gap-4 sm:flex-row">
                                <Link
                                    href="/auth/register"
                                    className="flex w-full items-center justify-center gap-2 rounded-lg bg-primary-foreground px-10 py-4 text-lg font-bold text-primary shadow-xl transition-all hover:bg-muted hover:shadow-2xl sm:w-auto"
                                >
                                    Créer un compte gratuit
                                    <ArrowRight className="h-6 w-6" />
                                </Link>
                                <Link
                                    href="/auth/login"
                                    className="rounded-lg border-2 border-primary-foreground px-10 py-4 text-lg font-bold text-primary-foreground transition-all hover:bg-primary-foreground hover:text-primary"
                                >
                                    J'ai déjà un compte
                                </Link>
                            </div>
                        </div>
                    </section>
                </main>

                <footer className="border-t border-border bg-background/80 px-6 py-6 text-center text-sm text-muted-foreground">
                    <p>&copy; 2026 Quiz Maker. Tous droits réservés.</p>
                </footer>
            </div>
        </>
    );
}
