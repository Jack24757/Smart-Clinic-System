/**
 * Helper UI bersama: toast, alert, modal, tombol loading, formatter, dan badge.
 * Semua data dari pengguna/server dimasukkan lewat textContent (anti-XSS).
 */

const TOAST_CONTAINER_ID = 'toastContainer';
let uiInitialized = false;

const TOAST_STYLES = {
    success: 'border-emerald-200 bg-emerald-50 text-emerald-900',
    error: 'border-rose-200 bg-rose-50 text-rose-900',
    warning: 'border-amber-200 bg-amber-50 text-amber-900',
    info: 'border-sky-200 bg-sky-50 text-sky-900',
};

const TOAST_DOTS = {
    success: 'bg-emerald-500',
    error: 'bg-rose-500',
    warning: 'bg-amber-500',
    info: 'bg-sky-500',
};

function ensureToastContainer() {
    let container = document.getElementById(TOAST_CONTAINER_ID);

    if (!container) {
        container = document.createElement('div');
        container.id = TOAST_CONTAINER_ID;
        container.className = 'pointer-events-none fixed right-4 top-4 z-[120] flex w-[calc(100%-2rem)] max-w-sm flex-col gap-2';
        container.setAttribute('aria-live', 'polite');
        container.setAttribute('aria-atomic', 'false');
        document.body.appendChild(container);
    }

    return container;
}

export function showToast(message, type = 'success', duration = 5000) {
    if (!message) {
        return;
    }

    const container = ensureToastContainer();
    const toast = document.createElement('div');
    toast.className = `pointer-events-auto flex items-start gap-3 rounded-xl border p-4 shadow-lg shadow-slate-900/5 ${TOAST_STYLES[type] || TOAST_STYLES.info}`;
    toast.setAttribute('role', type === 'error' ? 'alert' : 'status');

    const dot = document.createElement('span');
    dot.className = `mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full ${TOAST_DOTS[type] || TOAST_DOTS.info}`;

    const text = document.createElement('p');
    text.className = 'flex-1 text-sm font-medium leading-5';
    text.textContent = message;

    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'ml-1 rounded-md px-1 text-lg leading-none opacity-60 transition hover:opacity-100 focus:outline-none focus:ring-2 focus:ring-current';
    close.setAttribute('aria-label', 'Tutup notifikasi');
    close.textContent = '\u00d7';
    close.addEventListener('click', () => toast.remove());

    toast.append(dot, text, close);
    container.appendChild(toast);

    if (duration > 0) {
        window.setTimeout(() => toast.remove(), duration);
    }

    return toast;
}

export function showAlert(target, message, type = 'error') {
    const element = typeof target === 'string' ? document.getElementById(target) : target;

    if (!element) {
        return;
    }

    const styles = {
        error: 'border-rose-200 bg-rose-50 text-rose-800',
        warning: 'border-amber-200 bg-amber-50 text-amber-800',
        success: 'border-emerald-200 bg-emerald-50 text-emerald-800',
        info: 'border-sky-200 bg-sky-50 text-sky-800',
    };

    element.hidden = false;
    element.classList.remove('hidden');
    element.className = `mt-4 rounded-xl border px-4 py-3 text-sm font-medium leading-5 ${styles[type] || styles.error}`;
    element.setAttribute('role', type === 'error' ? 'alert' : 'status');
    element.textContent = message;
}

export function clearAlert(target) {
    const element = typeof target === 'string' ? document.getElementById(target) : target;

    if (!element) {
        return;
    }

    element.hidden = true;
    element.classList.add('hidden');
    element.textContent = '';
}

export function setButtonLoading(button, isLoading, loadingText = 'Memproses...') {
    if (!button) {
        return;
    }

    if (isLoading) {
        if (!button.dataset.originalHtml) {
            button.dataset.originalHtml = button.innerHTML;
        }

        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.classList.add('cursor-not-allowed', 'opacity-70');
        button.textContent = loadingText;

        return;
    }

    button.disabled = false;
    button.removeAttribute('aria-busy');
    button.classList.remove('cursor-not-allowed', 'opacity-70');

    if (button.dataset.originalHtml) {
        button.innerHTML = button.dataset.originalHtml;
        delete button.dataset.originalHtml;
    }
}

export function openModal(id) {
    const modal = document.getElementById(id);

    if (!modal) {
        return;
    }

    modal.classList.remove('hidden');
    modal.classList.add('flex');
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('overflow-hidden');

    const focusable = modal.querySelector('[data-autofocus], input:not([type="hidden"]), textarea, select')
        || modal.querySelector('button');
    window.setTimeout(() => focusable?.focus(), 60);
}

export function closeModal(id) {
    const modal = document.getElementById(id);

    if (!modal) {
        return;
    }

    modal.classList.add('hidden');
    modal.classList.remove('flex');
    modal.setAttribute('aria-hidden', 'true');

    if (!document.querySelector('[data-modal]:not(.hidden)')) {
        document.body.classList.remove('overflow-hidden');
    }
}

export function initUi() {
    if (uiInitialized) {
        return;
    }

    uiInitialized = true;

    document.addEventListener('click', (event) => {
        const closeButton = event.target.closest('[data-modal-close]');

        if (closeButton) {
            const modal = closeButton.closest('[data-modal]');

            if (modal) {
                closeModal(modal.id);
            }

            return;
        }

        const backdrop = event.target.closest('[data-modal-backdrop]');

        if (backdrop) {
            const modal = backdrop.closest('[data-modal]');

            if (modal) {
                closeModal(modal.id);
            }
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }

        document.querySelectorAll('[data-modal]:not(.hidden)').forEach((modal) => {
            closeModal(modal.id);
        });
    });
}

export function createEl(tag, { className = '', text = null, attrs = {} } = {}) {
    const element = document.createElement(tag);

    if (className) {
        element.className = className;
    }

    if (text !== null && text !== undefined) {
        element.textContent = text;
    }

    Object.entries(attrs).forEach(([key, value]) => {
        if (value !== null && value !== undefined) {
            element.setAttribute(key, value);
        }
    });

    return element;
}

export function formatValidationErrors(error) {
    const errors = error?.errors || {};
    const messages = Object.values(errors)
        .flat()
        .filter((message) => typeof message === 'string' && message.trim() !== '');

    return messages.length > 0 ? messages.join(' ') : error?.message || 'Data yang dikirim tidak valid.';
}

export function getTodayInputValue() {
    const now = new Date();
    const local = new Date(now.getTime() - now.getTimezoneOffset() * 60000);

    return local.toISOString().slice(0, 10);
}

function parseDateValue(value) {
    if (value instanceof Date) {
        return value;
    }

    const match = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})/);

    if (match) {
        return new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
    }

    return new Date(value);
}

export function formatDate(value, withWeekday = true) {
    if (!value) {
        return '-';
    }

    const date = parseDateValue(value);

    if (Number.isNaN(date.getTime())) {
        return String(value);
    }

    return new Intl.DateTimeFormat('id-ID', withWeekday
        ? { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' }
        : { day: '2-digit', month: 'short', year: 'numeric' }
    ).format(date);
}

export function formatTime(value) {
    if (!value) {
        return '-';
    }

    return String(value).slice(0, 5);
}

export function formatDateTime(dateValue, startTime, endTime) {
    const date = formatDate(dateValue, false);
    const start = formatTime(startTime);
    const end = endTime ? ` - ${formatTime(endTime)}` : '';

    return `${date} \u00b7 ${start}${end}`;
}

export function statusBadge(status) {
    const styles = {
        CONFIRMED: 'bg-sky-100 text-sky-700 ring-sky-200',
        CHECKED_IN: 'bg-amber-100 text-amber-700 ring-amber-200',
        COMPLETED: 'bg-emerald-100 text-emerald-700 ring-emerald-200',
        CANCELLED: 'bg-slate-100 text-slate-600 ring-slate-200',
        AVAILABLE: 'bg-emerald-100 text-emerald-700 ring-emerald-200',
        BOOKED: 'bg-rose-100 text-rose-700 ring-rose-200',
        CLOSED: 'bg-slate-100 text-slate-600 ring-slate-200',
        PENDING: 'bg-amber-100 text-amber-700 ring-amber-200',
        VERIFIED: 'bg-emerald-100 text-emerald-700 ring-emerald-200',
        REJECTED: 'bg-rose-100 text-rose-700 ring-rose-200',
        UMUM: 'bg-slate-100 text-slate-600 ring-slate-200',
        BPJS: 'bg-sky-100 text-sky-700 ring-sky-200',
        ASURANSI_SWASTA: 'bg-indigo-100 text-indigo-700 ring-indigo-200',
    };

    const labels = {
        CONFIRMED: 'Terkonfirmasi',
        CHECKED_IN: 'Check-in',
        COMPLETED: 'Selesai',
        CANCELLED: 'Dibatalkan',
        AVAILABLE: 'Tersedia',
        BOOKED: 'Terpesan',
        CLOSED: 'Ditutup',
        PENDING: 'Menunggu',
        VERIFIED: 'Terverifikasi',
        REJECTED: 'Ditolak',
        UMUM: 'Umum',
        BPJS: 'BPJS',
        ASURANSI_SWASTA: 'Asuransi Swasta',
    };

    return createEl('span', {
        className: `inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ${styles[status] || 'bg-slate-100 text-slate-600 ring-slate-200'}`,
        text: labels[status] || status || '-',
    });
}

export function initials(name) {
    return String(name || '?')
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word.charAt(0).toUpperCase())
        .join('');
}

export function roleLabel(role) {
    const labels = {
        PATIENT: 'Pasien',
        RECEPTIONIST: 'Resepsionis',
        DOCTOR: 'Dokter',
    };

    return labels[role] || role || '-';
}

export function emptyState(title, description) {
    const wrapper = createEl('div', {
        className: 'flex flex-col items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-white/60 px-6 py-12 text-center',
    });
    const icon = createEl('div', {
        className: 'mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-xl text-slate-400',
        text: '\u2695',
    });
    const heading = createEl('p', { className: 'text-sm font-semibold text-slate-700', text: title });
    const copy = createEl('p', { className: 'mt-1 max-w-sm text-sm text-slate-500', text: description });

    wrapper.append(icon, heading, copy);

    return wrapper;
}
