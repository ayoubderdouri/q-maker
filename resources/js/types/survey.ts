export type SurveyValue =
    | string
    | number
    | boolean
    | null
    | undefined
    | SurveyValue[]
    | { [key: string]: SurveyValue };

export type LocalizedText = string | Record<string, string>;

export type SurveyElement = {
    type: string;
    name: string;
    title?: LocalizedText;
    elements?: SurveyElement[];
    [key: string]: SurveyValue;
};

export type SurveyPage = {
    name: string;
    title?: LocalizedText;
    elements?: SurveyElement[];
    [key: string]: SurveyValue;
};

export type SurveyData = {
    title?: LocalizedText;
    description?: LocalizedText;
    pages?: SurveyPage[];
    elements?: SurveyElement[];
    [key: string]: SurveyValue;
};

export type Survey = {
    id: string;
    data: SurveyData;
    access_mode: 'public' | 'protected';
    is_published: boolean;
    single_use: boolean;
    share_url?: string;
    participants_count?: number;
    submissions_count?: number;
    participants?: SurveyParticipant[];
    submissions?: SurveySubmission[];
    created_at?: string;
    updated_at?: string;
};

export type SurveyFormData = {
    data: SurveyData;
    access_mode: 'public' | 'protected';
    single_use: boolean;
};

export type SurveyParticipant = {
    id: string;
    name: string;
    email: string;
    access_code: string;
    expires_at: string | null;
    used_at: string | null;
    created_at: string | null;
};

export type SurveySubmission = {
    id: string;
    answers: Record<string, SurveyValue>;
    participant: { name: string; email: string } | null;
    created_at: string | null;
};

export type SurveyTab = 'responses' | 'participants' | 'preview';
