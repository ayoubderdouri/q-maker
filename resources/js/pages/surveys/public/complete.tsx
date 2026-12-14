import { Head } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

export default function SurveyComplete({
    survey,
}: {
    survey: { id: string; title: string };
}) {
    return (
        <div className="flex min-h-screen items-center justify-center bg-muted/30 p-4">
            <Head title="Réponse enregistrée" />
            <Card className="w-full max-w-lg text-center">
                <CardHeader>
                    <CheckCircle2 className="mx-auto mb-3 size-12 text-green-600" />
                    <CardTitle>Merci pour votre participation</CardTitle>
                </CardHeader>
                <CardContent className="text-muted-foreground">
                    Votre réponse à « {survey.title} » a bien été enregistrée.
                </CardContent>
            </Card>
        </div>
    );
}
