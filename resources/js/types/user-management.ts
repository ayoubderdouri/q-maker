import type { UserRole } from './auth';

export type ManagedUser = {
    id: string;
    name: string;
    email: string;
    email_verified_at: string | null;
    is_active: boolean;
    role: UserRole | null;
    created_at: string | null;
    updated_at: string | null;
    is_current_user: boolean;
    can_change_role: boolean;
    can_change_status: boolean;
    can_delete: boolean;
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
};
