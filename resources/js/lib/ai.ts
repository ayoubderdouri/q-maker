export class ApiError extends Error {
    constructor(
        message: string,
        public readonly status: number,
        public readonly data: Record<string, unknown>,
    ) {
        super(message);
    }
}

function csrfToken(): string | null {
    const match = document.cookie
        .split('; ')
        .find((cookie) => cookie.startsWith('XSRF-TOKEN='));

    return match ? decodeURIComponent(match.split('=')[1]) : null;
}

export async function aiRequest<T>(
    url: string,
    init: RequestInit = {},
): Promise<T> {
    const headers = new Headers(init.headers);
    headers.set('Accept', 'application/json');

    if (!(init.body instanceof FormData)) {
        headers.set('Content-Type', 'application/json');
    }

    const token = csrfToken();
    if (token) {
        headers.set('X-XSRF-TOKEN', token);
    }

    const response = await fetch(url, {
        ...init,
        headers,
        credentials: 'same-origin',
    });

    if (response.status === 204) {
        return {} as T;
    }

    const data = (await response.json().catch(() => ({}))) as Record<
        string,
        unknown
    >;
    if (!response.ok) {
        throw new ApiError(
            typeof data.message === 'string'
                ? data.message
                : 'La requête a échoué.',
            response.status,
            data,
        );
    }

    return data as T;
}
