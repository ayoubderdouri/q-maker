import 'survey-core/i18n/french';

import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Model } from 'survey-core';
import { Survey as SurveyRenderer } from 'survey-react-ui';
import { surveyTheme, surveyTitle } from '@/lib/survey';
import type { Survey } from '@/types';

export default function PublicSurvey({ survey }: { survey: Survey }) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string>();
    const [model] = useState(() => {
        const surveyModel = new Model(survey.data);
        const theme = surveyTheme(survey.data);
        if (theme) surveyModel.applyTheme(theme);
        surveyModel.locale = 'fr';
        surveyModel.onComplete.add((sender) => {
            setProcessing(true);
            setError(undefined);
            router.post(
                `/s/${survey.id}/submit`,
                { answers: sender.data },
                {
                    onError: (errors) => {
                        setError(
                            Object.values(errors)[0] ||
                                'Votre réponse n’a pas pu être enregistrée.',
                        );
                        sender.clear(true, true);
                    },
                    onFinish: () => setProcessing(false),
                },
            );
        });

        return surveyModel;
    });

    return (
        <div className="min-h-screen bg-background">
            <Head title={surveyTitle(survey.data)} />
            <main className="mx-auto w-full max-w-4xl p-4 sm:p-8">
                {error && (
                    <div
                        role="alert"
                        className="mb-4 rounded-md border border-destructive/30 bg-destructive/10 p-4 text-sm text-destructive"
                    >
                        {error}
                    </div>
                )}
                <div
                    className={
                        processing ? 'pointer-events-none opacity-70' : ''
                    }
                >
                    <SurveyRenderer model={model} />
                </div>
            </main>
        </div>
    );
}
