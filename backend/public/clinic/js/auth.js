import {
    ApiError,
    apiRequest,
    clearSession,
    getStoredUser,
    getToken,
    redirectToLogin,
    setSession,
    updateStoredUser,
} from './api.js';
import {
    clearAlert,
    formatValidationErrors,
    getTodayInputValue,
    initUi,
    roleLabel,
    initials,
    setButtonLoading,
    showAlert,
    showToast,
} from './ui.js';

export function dashboardForRole(role) {
    const normalizedRole = String(role || '').trim().toUpperCase();
    const dashboards = {
        PATIENT: 'patient.html',
        RECEPTIONIST: 'receptionist.html',
        DOCTOR: 'doctor.html',
    };

    return dashboards[normalizedRole] || null;
}

function fillUserChrome(user) {
    document.querySelectorAll('[data-user-name]').forEach((element) => {
        element.textContent = user?.name || '-';
    });

    document.querySelectorAll('[data-user-role]').forEach((element) => {
        element.textContent = roleLabel(user?.role);
    });

    document.querySelectorAll('[data-user-initials]').forEach((element) => {
        element.textContent = initials(user?.name);
    });
}

export async function logout() {
    try {
        await apiRequest('/auth/logout', { method: 'POST' });
    } catch {
        // Token mungkin sudah kedaluwarsa; sesi lokal tetap wajib dibersihkan.
    } finally {
        clearSession();
        window.location.replace('index.html');
    }
}

function bindLogoutButtons() {
    document.querySelectorAll('[data-logout]').forEach((button) => {
        if (button.dataset.logoutBound === 'true') {
            return;
        }

        button.dataset.logoutBound = 'true';
        button.addEventListener('click', async () => {
            setButtonLoading(button, true, 'Keluar...');
            await logout();
        });
    });
}

/**
 * Validasi sesi + role sebelum halaman dashboard digunakan.
 * @returns {Promise<object>} user yang sedang login
 */
export async function guardPage(requiredRole) {
    const token = getToken();

    if (!token) {
        redirectToLogin();
        throw new Error('unauthenticated');
    }

    try {
        const response = await apiRequest('/me');
        const user = response?.data?.user;

        if (!user) {
            clearSession();
            redirectToLogin();
            throw new Error('invalid-session');
        }

        updateStoredUser(user);

        if (requiredRole && user.role !== requiredRole) {
            const target = dashboardForRole(user.role);

            if (target) {
                window.location.replace(target);
            } else {
                showToast('Role akun Anda tidak memiliki dashboard yang tersedia.', 'error');
            }

            throw new Error('forbidden-role');
        }

        fillUserChrome(user);
        bindLogoutButtons();

        return user;
    } catch (error) {
        if (error instanceof ApiError && error.status === 401) {
            clearSession();
            redirectToLogin();
        }

        throw error;
    }
}

function switchAuthTab(tabName) {
    const isLogin = tabName !== 'register';

    document.querySelectorAll('[data-auth-tab]').forEach((button) => {
        const active = button.dataset.authTab === (isLogin ? 'login' : 'register');

        button.classList.toggle('bg-white', active);
        button.classList.toggle('text-emerald-700', active);
        button.classList.toggle('shadow-sm', active);
        button.classList.toggle('text-slate-500', !active);
        button.setAttribute('aria-selected', String(active));
    });

    document.getElementById('loginPanel')?.classList.toggle('hidden', !isLogin);
    document.getElementById('registerPanel')?.classList.toggle('hidden', isLogin);
    clearAlert('loginAlert');
    clearAlert('registerAlert');

    if (window.location.hash !== (isLogin ? '' : '#register')) {
        history.replaceState(null, '', isLogin ? window.location.pathname : '#register');
    }
}

function collectRegisterPayload() {
    const insuranceType = document.getElementById('registerInsuranceType')?.value || 'UMUM';
    const insuranceNumber = document.getElementById('registerInsuranceNumber')?.value.trim() || null;

    return {
        name: document.getElementById('registerName')?.value.trim(),
        email: document.getElementById('registerEmail')?.value.trim(),
        password: document.getElementById('registerPassword')?.value,
        nik: document.getElementById('registerNik')?.value.trim(),
        date_of_birth: document.getElementById('registerDob')?.value,
        phone: document.getElementById('registerPhone')?.value.trim(),
        insurance_type: insuranceType,
        insurance_number: insuranceType === 'UMUM' ? null : insuranceNumber,
    };
}

function bindInsuranceFields() {
    const typeSelect = document.getElementById('registerInsuranceType');
    const numberWrapper = document.getElementById('insuranceNumberWrapper');
    const numberInput = document.getElementById('registerInsuranceNumber');

    if (!typeSelect || !numberWrapper || !numberInput) {
        return;
    }

    const sync = () => {
        const needsNumber = typeSelect.value === 'BPJS' || typeSelect.value === 'ASURANSI_SWASTA';

        numberWrapper.classList.toggle('hidden', !needsNumber);
        numberInput.required = needsNumber;

        if (!needsNumber) {
            numberInput.value = '';
        }
    };

    typeSelect.addEventListener('change', sync);
    sync();
}

async function redirectIfAlreadyAuthenticated() {
    if (!getToken()) {
        return false;
    }

    try {
        const response = await apiRequest('/me');
        const user = response?.data?.user;

        if (!user) {
            clearSession();
            return false;
        }

        updateStoredUser(user);
        const target = dashboardForRole(user.role);

        if (target) {
            window.location.replace(target);
            return true;
        }

        showToast('Dashboard untuk role akun ini belum tersedia.', 'warning');
        return false;
    } catch (error) {
        if (error instanceof ApiError && error.status === 401) {
            clearSession();
        }

        return false;
    }
}

function bindLoginForm() {
    const form = document.getElementById('loginForm');

    if (!form) {
        return;
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (!form.reportValidity()) {
            return;
        }

        const button = document.getElementById('loginSubmit');
        const alertBox = 'loginAlert';

        clearAlert(alertBox);
        setButtonLoading(button, true, 'Memproses...');

        try {
            const response = await apiRequest('/auth/login', {
                method: 'POST',
                auth: false,
                body: {
                    email: document.getElementById('loginEmail').value.trim(),
                    password: document.getElementById('loginPassword').value,
                },
            });

            const user = response?.data?.user;
            const token = response?.data?.token;

            if (!user || !token) {
                throw new ApiError('Respons login dari server tidak lengkap.');
            }

            setSession(token, user);
            showToast(response.message || 'Login berhasil.', 'success');

            const target = dashboardForRole(user.role);

            if (target) {
                window.location.replace(target);
                return;
            }

            showAlert(alertBox, 'Dashboard untuk role akun ini belum tersedia.', 'warning');
        } catch (error) {
            showAlert(
                alertBox,
                error.status === 422 ? formatValidationErrors(error) : error.message,
                'error'
            );
        } finally {
            setButtonLoading(button, false);
        }
    });
}

function bindRegisterForm() {
    const form = document.getElementById('registerForm');

    if (!form) {
        return;
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (!form.reportValidity()) {
            return;
        }

        const button = document.getElementById('registerSubmit');
        const alertBox = 'registerAlert';
        const payload = collectRegisterPayload();

        clearAlert(alertBox);
        setButtonLoading(button, true, 'Mendaftarkan...');

        try {
            const response = await apiRequest('/auth/register', {
                method: 'POST',
                auth: false,
                body: payload,
            });

            const user = response?.data?.user;
            const token = response?.data?.token;

            if (user && token) {
                setSession(token, user);
            }

            showToast(response.message || 'Registrasi berhasil.', 'success');
            window.location.replace('patient.html');
        } catch (error) {
            showAlert(
                alertBox,
                error.status === 422 ? formatValidationErrors(error) : error.message,
                'error'
            );
        } finally {
            setButtonLoading(button, false);
        }
    });
}

export async function initAuthPage() {
    initUi();

    const storedUser = getStoredUser();

    if (storedUser) {
        fillUserChrome(storedUser);
    }

    document.querySelectorAll('[data-auth-tab]').forEach((button) => {
        button.addEventListener('click', () => switchAuthTab(button.dataset.authTab));
    });

    switchAuthTab(window.location.hash === '#register' ? 'register' : 'login');
    bindInsuranceFields();

    const dobInput = document.getElementById('registerDob');

    if (dobInput) {
        dobInput.max = getTodayInputValue();
    }

    bindLoginForm();
    bindRegisterForm();

    await redirectIfAlreadyAuthenticated();
}

if (document.body?.dataset?.page === 'auth') {
    document.addEventListener('DOMContentLoaded', initAuthPage);
}
