/**
 * Konfigurasi global Client App.
 *
 * Ubah apiBaseUrl bila backend Laravel dijalankan dengan host/port berbeda.
 * - php artisan serve            -> http://127.0.0.1:8000/api
 * - XAMPP Apache (backend/public) -> http://localhost/smart-clinic-system/backend/public/api
 */
export const API_BASE_URL = 'http://127.0.0.1:8000/api';

export const APP_NAME = 'Smart Clinic System';

export const SESSION_KEYS = {
    token: 'smart_clinic_token',
    user: 'smart_clinic_user',
};
