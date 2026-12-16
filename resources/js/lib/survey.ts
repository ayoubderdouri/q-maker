import type { SurveyData, SurveyElement } from '@/types';
import type { ITheme } from 'survey-core';

export function surveyTheme(data: SurveyData): ITheme | undefined {
    const theme = data.theme;
    return theme && typeof theme === 'object' && !Array.isArray(theme)
        ? (theme as ITheme)
        : undefined;
}

function text(value: unknown): string | undefined {
    if (typeof value === 'string' && value.trim()) {
        return value;
    }

    if (value && typeof value === 'object') {
        const localized = value as Record<string, unknown>;
        const first =
            localized.fr ?? localized.default ?? Object.values(localized)[0];

        if (typeof first === 'string' && first.trim()) {
            return first;
        }
    }

    return undefined;
}

export function surveyTitle(data: SurveyData): string {
    return text(data.title) ?? 'Survey sans titre';
}

export function surveyDescription(data: SurveyData): string {
    return text(data.description) ?? '';
}

function countElements(elements: SurveyElement[] | undefined): number {
    return (elements ?? []).reduce((total, element) => {
        if (element.elements) {
            return total + countElements(element.elements);
        }

        return total + 1;
    }, 0);
}

export function surveyQuestionCount(data: SurveyData): number {
    const pageQuestions = (data.pages ?? []).reduce(
        (total, page) => total + countElements(page.elements),
        0,
    );

    return pageQuestions + countElements(data.elements);
}
