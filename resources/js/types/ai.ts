import type { SurveyData } from './survey';

export type AiMessage = {
    id: string;
    role: 'user' | 'assistant';
    content: string;
    status: 'completed' | 'failed';
    created_at: string | null;
    operation: {
        description: string;
        operations: Array<Record<string, unknown>>;
    } | null;
    files: Array<{
        id: string;
        original_name: string;
    }>;
};

export type AiConversationFile = {
    id: string;
    original_name: string;
    mime_type: string;
    size: number;
    processing_status: 'pending' | 'processing' | 'completed' | 'failed';
    processing_error: string | null;
    created_at: string | null;
};

export type SurveyVersion = {
    id: string;
    version_number: number;
    description: string;
    data: SurveyData;
    created_at: string | null;
};

export type AiConversation = {
    id: string;
    survey_id: string | null;
    title: string;
    draft_data: SurveyData;
    draft_revision: number;
    created_at: string | null;
    updated_at: string | null;
    messages: AiMessage[];
    files: AiConversationFile[];
    versions: SurveyVersion[];
};

export type AiConversationSummary = Pick<
    AiConversation,
    | 'id'
    | 'survey_id'
    | 'title'
    | 'draft_revision'
    | 'created_at'
    | 'updated_at'
>;
