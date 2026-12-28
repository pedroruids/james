import { API_URL } from './config';

export class ApiError extends Error {
    constructor(
        message: string,
        /** 0 quando não houve resposta (sem rede). */
        readonly status: number,
        readonly errors: Record<string, string[]> = {},
        readonly body: Record<string, unknown> = {},
    ) {
        super(message);
    }

    get offline(): boolean {
        return this.status === 0;
    }
}

let token: string | null = null;
let onUnauthorized: (() => void) | null = null;

export function setToken(value: string | null): void {
    token = value;
}

export function setUnauthorizedHandler(handler: (() => void) | null): void {
    onUnauthorized = handler;
}

export function authHeaders(): Record<string, string> {
    return token ? { Authorization: `Bearer ${token}` } : {};
}

type Options = { method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE'; body?: Record<string, unknown> };

export async function api<T>(path: string, { method = 'GET', body }: Options = {}): Promise<T> {
    let response: Response;
    const sentToken = token;

    try {
        response = await fetch(`${API_URL}/api/${path}`, {
            method,
            headers: {
                Accept: 'application/json',
                ...(body ? { 'Content-Type': 'application/json' } : {}),
                ...authHeaders(),
            },
            body: body ? JSON.stringify(body) : undefined,
        });
    } catch {
        throw new ApiError('Sem ligação ao james. Confirma a rede e tenta outra vez.', 0);
    }

    return parseResponse<T>(response.status, await response.text(), sentToken);
}

/** Lê a resposta ou lança um ApiError com uma mensagem que se possa mostrar. */
export function parseResponse<T>(status: number, text: string, sentToken = token): T {
    let data: Record<string, unknown> = {};
    try {
        data = text ? (JSON.parse(text) as Record<string, unknown>) : {};
    } catch {
        if (status < 400) {
            throw new ApiError('O james respondeu de forma inesperada. Tenta outra vez daqui a pouco.', status);
        }
    }

    if (status >= 200 && status < 300) {
        return data as T;
    }

    // Só termina a sessão se o token recusado ainda for o atual.
    if (status === 401 && sentToken !== null && sentToken === token) {
        onUnauthorized?.();
    }

    const errors = (data.errors ?? {}) as Record<string, string[]>;
    throw new ApiError(Object.values(errors)[0]?.[0] ?? messageFor(status), status, errors, data);
}

function messageFor(status: number): string {
    switch (status) {
        case 401:
            return 'A tua sessão terminou. Entra outra vez.';
        case 403:
            return 'Não tens acesso a isto.';
        case 404:
            return 'Isto já não existe.';
        case 413:
            return 'O ficheiro é grande demais.';
        case 429:
            return 'Demasiados pedidos seguidos. Espera um minuto e tenta outra vez.';
        default:
            return 'O james teve um problema. Tenta outra vez daqui a pouco.';
    }
}

export function errorMessage(error: unknown): string {
    return error instanceof ApiError ? error.message : 'Alguma coisa correu mal. Tenta outra vez.';
}
