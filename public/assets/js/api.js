/** Error devuelto por la API, con los mensajes por campo si los hay. */
export class ApiError extends Error {
    constructor(status, { code, message, fields = {} }) {
        super(message);
        this.status = status;
        this.code = code;
        this.fields = fields;
    }
}

export const session = { user: null, today: '', demo: false };
let csrfToken = '';

export async function api(method, path, body) {
    let response;
    try {
        response = await fetch(`/api${path}`, {
            method,
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
            body: body === undefined ? undefined : JSON.stringify(body),
        });
    } catch {
        throw new ApiError(0, { code: 'sin_conexion', message: 'No hay conexión con el servidor. Inténtalo de nuevo.' });
    }
    if (response.status === 204) {
        return null;
    }
    const data = await response.json().catch(() => null);
    if (!response.ok || data === null) {
        throw new ApiError(response.status, data?.error ?? { code: 'error', message: 'El servidor no respondió como se esperaba.' });
    }
    return data;
}

/** Peticiones que cambian la sesión: actualizan el usuario y el token CSRF. */
export async function sessionRequest(method, path, body) {
    const data = await api(method, path, body);
    session.user = data.user;
    session.today = data.today;
    session.demo = data.demo;
    csrfToken = data.csrf_token;
}

export function query(params) {
    const filled = Object.entries(params).filter(([, value]) => value !== '' && value !== null && value !== undefined);
    return filled.length ? `?${new URLSearchParams(filled)}` : '';
}
