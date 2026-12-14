import { API_BASE_URL, SESSION_KEYS } from './config.js';

/**
 * Error terstandar dari apiRequest.
 * `status` 0 berarti kegagalan jaringan / timeout.
 */
export class ApiError extends Error {
    constructor(message, { status = 0, errorCode = null, errors = {}, payload = null } = {}) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.errorCode = errorCode;
        this.errors = errors || {};
        this.payload = payload;
    }
}

export function getToken() {
    return localStorage.getItem(SESSION_KEYS.token);
}

export function getStoredUser() {
    try {
        return JSON.parse(localStorage.getItem(SESSION_KEYS.user) || 'null');
    } catch {
        return null;
    }
}

export function setSession(token, user) {
    localStorage.setItem(SESSION_KEYS.token, token);
    localStorage.setItem(SESSION_KEYS.user, JSON.stringify(user));
}

export function updateStoredUser(user) {
    localStorage.setItem(SESSION_KEYS.user, JSON.stringify(user));
}

export function clearSession() {
    localStorage.removeItem(SESSION_KEYS.token);
    localStorage.removeItem(SESSION_KEYS.user);
}

function isAuthPage() {
    return document.body?.dataset?.page === 'auth';
}

export function redirectToLogin() {
    if (!isAuthPage()) {
        window.location.replace('index.html');
    }
}

function buildUrl(path) {
    if (/^https?:\/\//i.test(path)) {
        return path;
    }

    return `${API_BASE_URL}${path.startsWith('/') ? path : `/${path}`}`;
}

/**
 * Pembungkus fetch() terpusat sesuai RULES.md:
 * - Selalu mengirim Accept: application/json.
 * - Menambahkan Authorization: Bearer <token> bila tersedia.
 * - Mengubah HTTP 401 menjadi pembersihan sesi + redirect ke halaman login.
 * - Melempar ApiError berisi status, message, error_code, dan errors (422).
 */
export async function apiRequest(path, options = {}) {
    const {
        method = 'GET',
        body = null,
        headers = {},
        auth = true,
        timeout = 15000,
    } = options;

    const requestHeaders = {
        Accept: 'application/json',
        ...headers,
    };

    const token = getToken();

    if (auth && token) {
        requestHeaders.Authorization = `Bearer ${token}`;
    }

    let requestBody = body;

    if (body !== null && body !== undefined) {
        if (body instanceof FormData) {
            requestBody = body;
        } else {
            requestHeaders['Content-Type'] = 'application/json';
            requestBody = JSON.stringify(body);
        }
    }

    const controller = new AbortController();
    const timeoutId = window.setTimeout(() => controller.abort(), timeout);

    let response;

    try {
        response = await fetch(buildUrl(path), {
            method,
            headers: requestHeaders,
            body: requestBody,
            signal: controller.signal,
        });
    } catch (error) {
        if (error?.name === 'AbortError') {
            throw new ApiError('Permintaan ke server melebihi batas waktu. Silakan coba lagi.', {
                status: 0,
            });
        }

        throw new ApiError(
            'Tidak dapat terhubung ke server. Pastikan backend Laravel sedang berjalan.',
            { status: 0 }
        );
    } finally {
        window.clearTimeout(timeoutId);
    }

    const rawText = await response.text();
    let payload = null;

    if (rawText) {
        try {
            payload = JSON.parse(rawText);
        } catch {
            payload = { message: rawText };
        }
    }

    if (!response.ok) {
        if (response.status === 401) {
            clearSession();
            redirectToLogin();
        }

        throw new ApiError(payload?.message || `Permintaan gagal (HTTP ${response.status}).`, {
            status: response.status,
            errorCode: payload?.error_code || null,
            errors: payload?.errors || {},
            payload,
        });
    }

    return payload;
}
