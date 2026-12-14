import { apiRequest } from './api.js';
import { guardPage } from './auth.js';
import {
    clearAlert,
    closeModal,
    createEl,
    emptyState,
    formatDate,
    formatDateTime,
    formatTime,
    formatValidationErrors,
    getTodayInputValue,
    initUi,
    openModal,
    setButtonLoading,
    showAlert,
    showToast,
    statusBadge,
} from './ui.js';

const state = {
    user: null,
    doctors: [],
    queue: [],
    records: [],
    schedules: [],
    scheduleAppointments: [],
    medicalTarget: null,
    quotaTarget: null,
};

document.addEventListener('DOMContentLoaded', init);

async function init() {
    initUi();

    try {
        state.user = await guardPage('RECEPTIONIST');
    } catch {
        return;
    }

    const today = getTodayInputValue();

    ['queueDate', 'recordsDate', 'scheduleDate', 'scheduleListDate'].forEach((id) => {
        const input = document.getElementById(id);

        if (input) {
            input.value = today;
        }
    });

    const createDate = document.getElementById('scheduleDate');
    createDate.min = today;
    document.getElementById('todayLabel').textContent = formatDate(today);

    bindTabs();
    bindQueueControls();
    bindScheduleControls();
    bindRecordControls();
    bindScheduleModal();
    bindQuotaModal();
    bindMedicalRecordModal();

    await Promise.all([
        loadDoctors(),
        loadQueue(),
        loadSchedules(),
        loadRecords(),
    ]);
}

function bindTabs() {
    document.querySelectorAll('[data-receptionist-tab]').forEach((button) => {
        button.addEventListener('click', () => {
            const tab = button.dataset.receptionistTab;
            setActiveTab(tab);

            if (tab === 'queue') {
                loadQueue();
            } else if (tab === 'schedules') {
                loadSchedules();
            } else if (tab === 'records') {
                loadRecords();
            }
        });
    });
}

function setActiveTab(tabName) {
    document.querySelectorAll('[data-receptionist-tab]').forEach((button) => {
        const active = button.dataset.receptionistTab === tabName;

        button.setAttribute('aria-selected', String(active));
        button.className = active
            ? 'rounded-xl bg-white px-4 py-2.5 text-sm font-bold text-teal-700 shadow-sm ring-1 ring-slate-200'
            : 'rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-500 transition hover:bg-white hover:text-slate-700';
    });

    document.querySelectorAll('[data-receptionist-panel]').forEach((panel) => {
        panel.classList.toggle('hidden', panel.dataset.receptionistPanel !== tabName);
    });
}

function bindQueueControls() {
    document.getElementById('refreshQueueBtn').addEventListener('click', loadQueue);
    document.getElementById('queueDate').addEventListener('change', loadQueue);
}

function bindScheduleControls() {
    document.getElementById('createScheduleForm').addEventListener('submit', createSchedule);
    document.getElementById('refreshSchedulesBtn').addEventListener('click', loadSchedules);
    document.getElementById('scheduleListDate').addEventListener('change', loadSchedules);
}

function bindRecordControls() {
    document.getElementById('refreshRecordsBtn').addEventListener('click', loadRecords);
    document.getElementById('recordsDate').addEventListener('change', loadRecords);
}

function bindScheduleModal() {
    document.getElementById('editScheduleForm').addEventListener('submit', saveScheduleEdit);
}

function bindQuotaModal() {
    document.getElementById('quotaForm').addEventListener('submit', saveQuota);
    document.getElementById('quotaMax').addEventListener('input', syncQuotaPreview);
}

function bindMedicalRecordModal() {
    document.getElementById('medicalRecordForm').addEventListener('submit', saveMedicalRecord);
}

async function loadDoctors() {
    try {
        const response = await apiRequest('/doctors');
        state.doctors = Array.isArray(response?.data) ? response.data : [];

        fillDoctorSelect(document.getElementById('scheduleDoctor'), true);
        fillDoctorSelect(document.getElementById('editScheduleDoctor'), false);
    } catch (error) {
        showAlert('scheduleAlert', error.message, 'error');
    }
}

function fillDoctorSelect(select, withPlaceholder) {
    if (!select) {
        return;
    }

    select.replaceChildren();

    if (withPlaceholder) {
        select.appendChild(createEl('option', { text: 'Pilih dokter', attrs: { value: '' } }));
    }

    state.doctors.forEach((doctor) => {
        const name = doctor.name || doctor.user?.name || `Dokter #${doctor.id}`;
        const specialization = doctor.specialization ? ` - ${doctor.specialization}` : '';

        select.appendChild(createEl('option', {
            text: `${name}${specialization}`,
            attrs: { value: doctor.id },
        }));
    });
}

async function loadQueue() {
    const button = document.getElementById('refreshQueueBtn');
    const loading = document.getElementById('queueLoading');
    const empty = document.getElementById('queueEmpty');
    const body = document.getElementById('queueTableBody');
    const date = document.getElementById('queueDate').value;

    clearAlert('queueAlert');
    setButtonLoading(button, true, 'Memuat...');
    loading.classList.remove('hidden');
    empty.classList.add('hidden');
    body.replaceChildren();

    try {
        const params = new URLSearchParams({
            date,
            per_page: '100',
        });
        const response = await apiRequest(`/appointments?${params.toString()}`);

        state.queue = Array.isArray(response?.data?.items) ? response.data.items : [];
        renderQueue();
    } catch (error) {
        state.queue = [];
        showAlert('queueAlert', error.message, 'error');
        renderQueue();
    } finally {
        loading.classList.add('hidden');
        setButtonLoading(button, false);
        updateStats();
    }
}

function renderQueue() {
    const body = document.getElementById('queueTableBody');
    const empty = document.getElementById('queueEmpty');

    body.replaceChildren();

    if (state.queue.length === 0) {
        empty.classList.remove('hidden');
        empty.replaceChildren(emptyState(
            'Belum ada reservasi',
            'Tidak ada reservasi pada tanggal ini. Reservasi pasien akan muncul di sini secara otomatis.'
        ));
        return;
    }

    empty.classList.add('hidden');

    state.queue.forEach((appointment) => {
        body.appendChild(createQueueRow(appointment));
    });
}

function createQueueRow(appointment) {
    const patient = appointment.patient || {};
    const patientUser = patient.user || {};
    const schedule = appointment.schedule || {};
    const doctor = schedule.doctor || {};

    const row = createEl('tr', { className: 'align-top transition hover:bg-slate-50/70' });

    const patientCell = createEl('td', { className: 'px-5 py-4' });
    patientCell.append(
        createEl('p', { className: 'font-semibold text-slate-800', text: patientUser.name || 'Pasien' }),
        createEl('p', { className: 'mt-0.5 text-xs text-slate-400', text: `NIK ${patient.nik || '-'}` }),
        createEl('p', { className: 'mt-0.5 text-xs text-slate-400', text: patient.phone || '-' })
    );

    const queueCell = createEl('td', { className: 'px-5 py-4' });
    queueCell.appendChild(createEl('span', {
        className: 'inline-flex items-center rounded-lg bg-teal-50 px-2.5 py-1 font-mono text-sm font-extrabold text-teal-700 ring-1 ring-inset ring-teal-200',
        text: appointment.queue_number || '-',
    }));

    const scheduleCell = createEl('td', { className: 'px-5 py-4' });
    scheduleCell.append(
        createEl('p', { className: 'font-semibold text-slate-800', text: doctor.name || 'Dokter' }),
        createEl('p', { className: 'mt-0.5 text-xs text-slate-400', text: doctor.specialization || 'Praktik umum' }),
        createEl('p', {
            className: 'mt-1 text-xs font-medium text-slate-500',
            text: formatDateTime(schedule.schedule_date, schedule.start_time, schedule.end_time),
        })
    );

    const codeCell = createEl('td', { className: 'px-5 py-4' });
    codeCell.append(
        createEl('span', { className: 'font-mono text-xs font-bold text-slate-700', text: appointment.booking_code || '-' })
    );

    if (appointment.notes) {
        codeCell.appendChild(createEl('p', {
            className: 'mt-1 max-w-[180px] text-xs leading-5 text-slate-400',
            text: appointment.notes,
        }));
    }

    const insuranceCell = createEl('td', { className: 'px-5 py-4' });
    const insuranceWrap = createEl('div', { className: 'flex flex-col items-start gap-1.5' });
    insuranceWrap.appendChild(statusBadge(patient.insurance_type || 'UMUM'));

    if (patient.insurance_type && patient.insurance_type !== 'UMUM') {
        insuranceWrap.appendChild(statusBadge(patient.insurance_status || 'PENDING'));
    }

    if (patient.insurance_type !== 'UMUM' && patient.insurance_status !== 'VERIFIED' && patient.id) {
        const verifyButton = createEl('button', {
            className: 'mt-0.5 rounded-lg border border-teal-200 bg-teal-50 px-2.5 py-1 text-[11px] font-bold text-teal-700 transition hover:bg-teal-100 focus:outline-none focus:ring-2 focus:ring-teal-500/20',
            text: patient.insurance_status === 'REJECTED' ? 'Verifikasi Ulang' : 'Verifikasi',
            attrs: { type: 'button' },
        });

        verifyButton.addEventListener('click', () => verifyInsurance(patient, verifyButton));
        insuranceWrap.appendChild(verifyButton);
    }

    insuranceCell.appendChild(insuranceWrap);

    const statusCell = createEl('td', { className: 'px-5 py-4' });
    statusCell.appendChild(statusBadge(appointment.status));

    const actionCell = createEl('td', { className: 'px-5 py-4' });
    actionCell.appendChild(createQueueActions(appointment));

    row.append(patientCell, queueCell, scheduleCell, codeCell, insuranceCell, statusCell, actionCell);

    return row;
}

function createQueueActions(appointment) {
    const wrapper = createEl('div', { className: 'flex flex-wrap justify-end gap-2' });

    if (appointment.status === 'CONFIRMED') {
        wrapper.appendChild(actionButton('Check-in', 'teal', (button) => updateAppointmentStatus(appointment, 'CHECKED_IN', button)));
        wrapper.appendChild(actionButton('Batalkan', 'rose', (button) => updateAppointmentStatus(appointment, 'CANCELLED', button)));
    }

    if (appointment.status === 'CHECKED_IN') {
        wrapper.appendChild(actionButton('Selesaikan', 'emerald', (button) => updateAppointmentStatus(appointment, 'COMPLETED', button)));
        wrapper.appendChild(actionButton(
            appointment.medical_record ? 'Update Rekam Medis' : 'Rekam Medis',
            'outline',
            () => openMedicalRecordModal(appointment)
        ));
    }

    if (appointment.status === 'COMPLETED') {
        wrapper.appendChild(actionButton(
            appointment.medical_record ? 'Update Rekam Medis' : 'Isi Rekam Medis',
            'outline',
            () => openMedicalRecordModal(appointment)
        ));
    }

    if (wrapper.childElementCount === 0) {
        wrapper.appendChild(createEl('span', { className: 'text-xs text-slate-400', text: 'Tidak ada aksi' }));
    }

    return wrapper;
}

function actionButton(label, variant, onClick) {
    const styles = {
        teal: 'bg-teal-700 text-white hover:bg-teal-800 focus:ring-teal-500/30',
        emerald: 'bg-emerald-600 text-white hover:bg-emerald-700 focus:ring-emerald-500/30',
        rose: 'border border-rose-200 bg-white text-rose-600 hover:bg-rose-50 focus:ring-rose-500/10',
        outline: 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 focus:ring-slate-500/10',
    };

    const button = createEl('button', {
        className: `whitespace-nowrap rounded-lg px-3 py-2 text-xs font-bold transition focus:outline-none focus:ring-4 ${styles[variant] || styles.outline}`,
        text: label,
        attrs: { type: 'button' },
    });

    button.addEventListener('click', () => onClick(button));

    return button;
}

async function updateAppointmentStatus(appointment, status, button) {
    if (status === 'CANCELLED') {
        const confirmed = window.confirm(
            `Batalkan reservasi ${appointment.booking_code}? Slot akan dikembalikan ke status tersedia.`
        );

        if (!confirmed) {
            return;
        }
    }

    clearAlert('queueAlert');
    setButtonLoading(button, true, 'Memproses...');

    try {
        const response = await apiRequest(`/appointments/${appointment.id}/status`, {
            method: 'PATCH',
            body: { status },
        });

        showToast(response.message || 'Status reservasi berhasil diperbarui.', 'success');

        await Promise.all([
            loadQueue(),
            loadRecords(),
            loadSchedules(),
        ]);
    } catch (error) {
        showAlert(
            'queueAlert',
            error.status === 422 ? formatValidationErrors(error) : error.message,
            'error'
        );
    } finally {
        setButtonLoading(button, false);
    }
}

async function verifyInsurance(patient, button) {
    const confirmed = window.confirm(
        `Verifikasi asuransi ${patient.insurance_type} untuk pasien ini?`
    );

    if (!confirmed) {
        return;
    }

    clearAlert('queueAlert');
    setButtonLoading(button, true, 'Memverifikasi...');

    try {
        const response = await apiRequest(`/patients/${patient.id}/insurance`, {
            method: 'PATCH',
            body: { insurance_status: 'VERIFIED' },
        });

        showToast(response.message || 'Asuransi pasien berhasil diverifikasi.', 'success');

        await Promise.all([
            loadQueue(),
            loadRecords(),
        ]);
    } catch (error) {
        showAlert(
            'queueAlert',
            error.status === 422 ? formatValidationErrors(error) : error.message,
            'error'
        );
    } finally {
        setButtonLoading(button, false);
    }
}

async function loadSchedules() {
    const button = document.getElementById('refreshSchedulesBtn');
    const loading = document.getElementById('scheduleLoading');
    const empty = document.getElementById('scheduleEmpty');
    const body = document.getElementById('scheduleTableBody');
    const date = document.getElementById('scheduleListDate').value;

    clearAlert('scheduleListAlert');
    setButtonLoading(button, true, 'Memuat...');
    loading.classList.remove('hidden');
    empty.classList.add('hidden');
    body.replaceChildren();

    try {
        const [scheduleResponse, appointmentResponse] = await Promise.all([
            apiRequest(`/schedules/manage?date=${encodeURIComponent(date)}`),
            apiRequest(`/appointments?date=${encodeURIComponent(date)}&per_page=100`).catch(() => null),
        ]);

        state.schedules = Array.isArray(scheduleResponse?.data) ? scheduleResponse.data : [];
        const appointments = Array.isArray(appointmentResponse?.data?.items)
            ? appointmentResponse.data.items
            : [];

        state.scheduleAppointments = appointments.filter((appointment) => appointment.status !== 'CANCELLED');
        renderSchedules();
    } catch (error) {
        state.schedules = [];
        showAlert('scheduleListAlert', error.message, 'error');
        renderSchedules();
    } finally {
        loading.classList.add('hidden');
        setButtonLoading(button, false);
    }
}

function renderSchedules() {
    const body = document.getElementById('scheduleTableBody');
    const empty = document.getElementById('scheduleEmpty');

    body.replaceChildren();

    if (state.schedules.length === 0) {
        empty.classList.remove('hidden');
        empty.replaceChildren(emptyState(
            'Belum ada slot jadwal',
            'Tambahkan slot praktik dokter melalui formulir di samping, lalu pilih tanggal ini untuk melihatnya.'
        ));
        return;
    }

    empty.classList.add('hidden');

    state.schedules.forEach((schedule) => {
        body.appendChild(createScheduleRow(schedule));
    });
}

function bookedCountFor(schedule) {
    const rawCount = schedule?.booked_count;
    const counted = rawCount === null || rawCount === undefined ? Number.NaN : Number(rawCount);

    if (Number.isFinite(counted)) {
        return counted;
    }

    return queueNumbersFor(schedule).length;
}

function queueNumbersFor(schedule) {
    return state.scheduleAppointments
        .filter((appointment) => String(appointment.schedule_id) === String(schedule.id))
        .slice()
        .sort((a, b) => Number(a.queue_sequence || 0) - Number(b.queue_sequence || 0))
        .map((appointment) => appointment.queue_number)
        .filter(Boolean);
}

function createScheduleRow(schedule) {
    const doctor = schedule.doctor || {};
    const bookedCount = bookedCountFor(schedule);
    const maxQuota = Math.max(1, Number(schedule.max_quota) || 1);
    const remaining = Math.max(0, maxQuota - bookedCount);
    const isFull = remaining <= 0;
    const row = createEl('tr', { className: 'align-top transition hover:bg-slate-50/70' });

    const doctorCell = createEl('td', { className: 'px-3 py-2.5 sm:px-4 sm:py-3' });
    doctorCell.append(
        createEl('p', { className: 'font-semibold text-slate-800', text: doctor.name || 'Dokter' }),
        createEl('p', { className: 'mt-0.5 text-xs text-slate-400', text: doctor.specialization || 'Praktik umum' })
    );

    const dateCell = createEl('td', {
        className: 'whitespace-nowrap px-3 py-2.5 text-sm text-slate-600 sm:px-4 sm:py-3',
        text: formatDate(schedule.schedule_date, false),
    });

    const timeCell = createEl('td', {
        className: 'whitespace-nowrap px-3 py-2.5 text-sm font-semibold text-slate-700 sm:px-4 sm:py-3',
        text: `${formatTime(schedule.start_time)} - ${formatTime(schedule.end_time)}`,
    });

    const quotaCell = createEl('td', { className: 'px-3 py-2.5 sm:px-4 sm:py-3' });
    const quotaWrap = createEl('div', { className: 'min-w-[130px] space-y-1.5' });
    const quotaHeader = createEl('div', { className: 'flex items-center justify-between gap-2' });
    quotaHeader.append(
        createEl('span', {
            className: isFull ? 'text-[11px] font-bold text-rose-600' : 'text-[11px] font-bold text-teal-700',
            text: `${bookedCount} / ${maxQuota} Terisi`,
        }),
        createEl('span', {
            className: 'font-mono text-[11px] font-semibold text-slate-400',
            text: isFull ? 'PENUH' : `Sisa ${remaining}`,
        })
    );

    const progressTrack = createEl('div', {
        className: 'h-1.5 w-full overflow-hidden rounded-full bg-slate-100',
    });
    const progressFill = createEl('div', {
        className: `h-full rounded-full transition-all ${isFull ? 'bg-rose-500' : 'bg-teal-500'}`,
    });
    progressFill.style.width = `${Math.min(100, Math.round((bookedCount / maxQuota) * 100))}%`;
    progressTrack.appendChild(progressFill);

    const numberList = createEl('div', { className: 'flex flex-wrap gap-1' });
    const numbers = queueNumbersFor(schedule);

    if (numbers.length === 0) {
        numberList.appendChild(createEl('span', {
            className: 'text-[11px] font-medium text-slate-400',
            text: 'Belum ada antrean',
        }));
    } else {
        numbers.forEach((queueNumber) => {
            numberList.appendChild(createEl('span', {
                className: 'inline-flex items-center rounded-md bg-teal-50 px-1.5 py-0.5 font-mono text-[10px] font-bold text-teal-700 ring-1 ring-inset ring-teal-200',
                text: queueNumber,
            }));
        });
    }

    quotaWrap.append(quotaHeader, progressTrack, numberList);
    quotaCell.appendChild(quotaWrap);

    const statusCell = createEl('td', { className: 'whitespace-nowrap px-3 py-2.5 sm:px-4 sm:py-3' });
    statusCell.appendChild(statusBadge(schedule.status));

    const actionCell = createEl('td', { className: 'px-3 py-2.5 sm:px-4 sm:py-3' });
    const actions = createEl('div', { className: 'flex flex-wrap items-center justify-end gap-2 whitespace-nowrap' });

    actions.appendChild(actionButton('Atur Kuota', 'teal', () => openQuotaModal(schedule)));

    if (bookedCount === 0 && schedule.status !== 'BOOKED') {
        actions.appendChild(actionButton('Edit', 'outline', () => openScheduleModal(schedule)));

        if (schedule.status === 'AVAILABLE') {
            actions.appendChild(actionButton('Tutup', 'rose', (button) => toggleScheduleStatus(schedule, 'CLOSED', button)));
        } else if (schedule.status === 'CLOSED') {
            actions.appendChild(actionButton('Buka', 'teal', (button) => toggleScheduleStatus(schedule, 'AVAILABLE', button)));
        }

        actions.appendChild(actionButton('Hapus', 'rose', (button) => deleteSchedule(schedule, button)));
    } else {
        actions.appendChild(createEl('span', {
            className: 'self-center text-[11px] font-medium text-slate-400',
            text: isFull ? 'Slot penuh' : 'Antrean aktif',
        }));
    }

    actionCell.appendChild(actions);

    row.append(doctorCell, dateCell, timeCell, quotaCell, statusCell, actionCell);

    return row;
}

async function createSchedule(event) {
    event.preventDefault();

    const form = event.currentTarget;

    if (!form.reportValidity()) {
        return;
    }

    const button = document.getElementById('createScheduleBtn');
    const startTime = document.getElementById('scheduleStart').value;
    const endTime = document.getElementById('scheduleEnd').value;
    const maxQuota = Number(document.getElementById('scheduleMaxQuota').value);
    const queuePrefix = document.getElementById('scheduleQueuePrefix').value.trim().toUpperCase();

    clearAlert('scheduleAlert');

    if (endTime <= startTime) {
        showAlert('scheduleAlert', 'Jam selesai harus lebih besar dari jam mulai.', 'error');
        return;
    }

    if (!Number.isInteger(maxQuota) || maxQuota < 1 || maxQuota > 15) {
        showAlert('scheduleAlert', 'Batas maksimal antrean harus berupa bilangan bulat antara 1 sampai 15.', 'error');
        return;
    }

    if (!/^[A-Z0-9]{1,5}$/.test(queuePrefix)) {
        showAlert('scheduleAlert', 'Kode awalan antrean wajib diisi 1–5 karakter huruf atau angka.', 'error');
        return;
    }

    setButtonLoading(button, true, 'Menyimpan...');

    try {
        const response = await apiRequest('/schedules', {
            method: 'POST',
            body: {
                doctor_id: Number(document.getElementById('scheduleDoctor').value),
                schedule_date: document.getElementById('scheduleDate').value,
                start_time: startTime,
                end_time: endTime,
                max_quota: maxQuota,
                queue_prefix: queuePrefix,
                status: document.getElementById('scheduleStatus').value,
            },
        });

        showToast(response.message || 'Slot jadwal berhasil dibuat.', 'success');
        document.getElementById('scheduleStart').value = '';
        document.getElementById('scheduleEnd').value = '';
        document.getElementById('scheduleMaxQuota').value = '15';
        document.getElementById('scheduleQueuePrefix').value = 'A';
        document.getElementById('scheduleListDate').value = document.getElementById('scheduleDate').value;

        await loadSchedules();
    } catch (error) {
        showAlert(
            'scheduleAlert',
            error.status === 422 ? formatValidationErrors(error) : error.message,
            'error'
        );
    } finally {
        setButtonLoading(button, false);
    }
}

function openScheduleModal(schedule) {
    const doctorSelect = document.getElementById('editScheduleDoctor');

    fillDoctorSelect(doctorSelect, false);
    document.getElementById('editScheduleId').value = schedule.id;
    document.getElementById('editScheduleDoctor').value = String(schedule.doctor_id);
    document.getElementById('editScheduleDate').value = schedule.schedule_date;
    document.getElementById('editScheduleStart').value = formatTime(schedule.start_time);
    document.getElementById('editScheduleEnd').value = formatTime(schedule.end_time);
    document.getElementById('editScheduleStatus').value = schedule.status === 'AVAILABLE'
        ? 'AVAILABLE'
        : 'CLOSED';

    clearAlert('scheduleModalAlert');
    openModal('scheduleModal');
}

function updateQuotaPreview(schedule, bookedCount, maxQuota) {
    const ratio = maxQuota > 0 ? Math.min(100, Math.round((bookedCount / maxQuota) * 100)) : 0;
    const isFull = bookedCount >= maxQuota;

    document.getElementById('quotaFilledLabel').textContent = `${bookedCount} / ${maxQuota} terisi`;
    document.getElementById('quotaFilledLabel').className = isFull
        ? 'font-mono text-sm font-extrabold text-rose-700'
        : 'font-mono text-sm font-extrabold text-teal-800';

    const bar = document.getElementById('quotaProgressBar');
    bar.style.width = `${ratio}%`;
    bar.className = `h-full rounded-full transition-all ${isFull ? 'bg-rose-500' : 'bg-teal-600'}`;

    const list = document.getElementById('quotaNumberList');
    const numbers = queueNumbersFor(schedule);

    list.replaceChildren();

    if (numbers.length === 0) {
        list.appendChild(createEl('span', {
            className: 'text-[11px] font-medium text-teal-700/70',
            text: 'Belum ada nomor antrean yang terisi.',
        }));
    } else {
        numbers.forEach((queueNumber) => {
            list.appendChild(createEl('span', {
                className: 'inline-flex items-center rounded-md bg-white px-2 py-0.5 font-mono text-[11px] font-bold text-teal-700 ring-1 ring-inset ring-teal-200',
                text: queueNumber,
            }));
        });
    }
}

function syncQuotaPreview() {
    if (!state.quotaTarget) {
        return;
    }

    const bookedCount = bookedCountFor(state.quotaTarget);
    const maxQuota = Math.max(1, Number(document.getElementById('quotaMax').value) || 1);

    updateQuotaPreview(state.quotaTarget, bookedCount, maxQuota);
}

function openQuotaModal(schedule) {
    state.quotaTarget = schedule;

    const doctor = schedule.doctor || {};
    const bookedCount = bookedCountFor(schedule);
    const maxQuota = Math.max(1, Number(schedule.max_quota) || 1);

    document.getElementById('quotaScheduleId').value = schedule.id;
    document.getElementById('quotaMax').value = String(maxQuota);
    document.getElementById('quotaPrefix').value = schedule.queue_prefix || 'A';
    document.getElementById('quotaScheduleInfo').textContent = [
        doctor.name || 'Dokter',
        formatDate(schedule.schedule_date),
        `${formatTime(schedule.start_time)} - ${formatTime(schedule.end_time)}`,
    ].join(' \u00b7 ');

    updateQuotaPreview(schedule, bookedCount, maxQuota);

    clearAlert('quotaAlert');
    setButtonLoading(document.getElementById('saveQuotaBtn'), false);
    openModal('quotaModal');
}

async function saveQuota(event) {
    event.preventDefault();

    const form = event.currentTarget;

    if (!form.reportValidity() || !state.quotaTarget) {
        return;
    }

    const maxQuota = Number(document.getElementById('quotaMax').value);
    const queuePrefix = document.getElementById('quotaPrefix').value.trim().toUpperCase();

    clearAlert('quotaAlert');

    if (!Number.isInteger(maxQuota) || maxQuota < 1 || maxQuota > 15) {
        showAlert('quotaAlert', 'Batas maksimal antrean harus berupa bilangan bulat antara 1 sampai 15.', 'error');
        return;
    }

    if (!/^[A-Z0-9]{1,5}$/.test(queuePrefix)) {
        showAlert('quotaAlert', 'Kode awalan antrean wajib diisi 1–5 karakter huruf atau angka.', 'error');
        return;
    }

    const button = document.getElementById('saveQuotaBtn');
    const scheduleId = state.quotaTarget.id;

    setButtonLoading(button, true, 'Menyimpan...');

    try {
        const response = await apiRequest(`/schedules/${scheduleId}/quota`, {
            method: 'PATCH',
            body: {
                max_quota: maxQuota,
                queue_prefix: queuePrefix,
            },
        });

        showToast(response.message || 'Pengaturan kuota antrean berhasil diperbarui.', 'success');
        closeModal('quotaModal');
        state.quotaTarget = null;

        await Promise.all([
            loadSchedules(),
            loadQueue(),
        ]);
    } catch (error) {
        showAlert(
            'quotaAlert',
            error.status === 422 ? formatValidationErrors(error) : error.message,
            'error'
        );
    } finally {
        setButtonLoading(button, false);
    }
}

async function saveScheduleEdit(event) {
    event.preventDefault();

    const form = event.currentTarget;

    if (!form.reportValidity()) {
        return;
    }

    const id = document.getElementById('editScheduleId').value;
    const button = document.getElementById('saveScheduleBtn');
    const startTime = document.getElementById('editScheduleStart').value;
    const endTime = document.getElementById('editScheduleEnd').value;

    clearAlert('scheduleModalAlert');

    if (endTime <= startTime) {
        showAlert('scheduleModalAlert', 'Jam selesai harus lebih besar dari jam mulai.', 'error');
        return;
    }

    setButtonLoading(button, true, 'Menyimpan...');

    try {
        const response = await apiRequest(`/schedules/${id}`, {
            method: 'PATCH',
            body: {
                doctor_id: Number(document.getElementById('editScheduleDoctor').value),
                schedule_date: document.getElementById('editScheduleDate').value,
                start_time: startTime,
                end_time: endTime,
                status: document.getElementById('editScheduleStatus').value,
            },
        });

        showToast(response.message || 'Slot jadwal berhasil diperbarui.', 'success');
        closeModal('scheduleModal');
        await loadSchedules();
    } catch (error) {
        showAlert(
            'scheduleModalAlert',
            error.status === 422 ? formatValidationErrors(error) : error.message,
            'error'
        );
    } finally {
        setButtonLoading(button, false);
    }
}

async function toggleScheduleStatus(schedule, status, button) {
    clearAlert('scheduleListAlert');
    setButtonLoading(button, true, 'Memproses...');

    try {
        const response = await apiRequest(`/schedules/${schedule.id}`, {
            method: 'PATCH',
            body: { status },
        });

        showToast(response.message || 'Status slot jadwal berhasil diperbarui.', 'success');
        await loadSchedules();
    } catch (error) {
        showAlert(
            'scheduleListAlert',
            error.status === 422 ? formatValidationErrors(error) : error.message,
            'error'
        );
    } finally {
        setButtonLoading(button, false);
    }
}

async function deleteSchedule(schedule, button) {
    const confirmed = window.confirm(
        `Hapus slot ${formatTime(schedule.start_time)} - ${formatTime(schedule.end_time)}? Tindakan ini tidak dapat dibatalkan.`
    );

    if (!confirmed) {
        return;
    }

    clearAlert('scheduleListAlert');
    setButtonLoading(button, true, 'Menghapus...');

    try {
        const response = await apiRequest(`/schedules/${schedule.id}`, {
            method: 'DELETE',
        });

        showToast(response.message || 'Slot jadwal berhasil dihapus.', 'success');
        await loadSchedules();
    } catch (error) {
        showAlert('scheduleListAlert', error.message, 'error');
    } finally {
        setButtonLoading(button, false);
    }
}

async function loadRecords() {
    const button = document.getElementById('refreshRecordsBtn');
    const loading = document.getElementById('recordsLoading');
    const empty = document.getElementById('recordsEmpty');
    const body = document.getElementById('recordsTableBody');
    const date = document.getElementById('recordsDate').value;

    clearAlert('recordsAlert');
    setButtonLoading(button, true, 'Memuat...');
    loading.classList.remove('hidden');
    empty.classList.add('hidden');
    body.replaceChildren();

    try {
        const params = new URLSearchParams({
            date,
            per_page: '100',
        });
        const response = await apiRequest(`/appointments?${params.toString()}`);
        const items = Array.isArray(response?.data?.items) ? response.data.items : [];

        state.records = items.filter((appointment) => (
            appointment.status === 'CHECKED_IN' || appointment.status === 'COMPLETED'
        ));

        renderRecords();
    } catch (error) {
        state.records = [];
        showAlert('recordsAlert', error.message, 'error');
        renderRecords();
    } finally {
        loading.classList.add('hidden');
        setButtonLoading(button, false);
        updateStats();
    }
}

function renderRecords() {
    const body = document.getElementById('recordsTableBody');
    const empty = document.getElementById('recordsEmpty');

    body.replaceChildren();

    if (state.records.length === 0) {
        empty.classList.remove('hidden');
        empty.replaceChildren(emptyState(
            'Belum ada pasien untuk direkam',
            'Rekam medis dasar dapat diisi setelah pasien melakukan check-in pada hari tersebut.'
        ));
        return;
    }

    empty.classList.add('hidden');

    state.records.forEach((appointment) => {
        body.appendChild(createRecordRow(appointment));
    });
}

function createRecordRow(appointment) {
    const patient = appointment.patient || {};
    const patientUser = patient.user || {};
    const schedule = appointment.schedule || {};
    const doctor = schedule.doctor || {};
    const record = appointment.medical_record;

    const row = createEl('tr', { className: 'align-top transition hover:bg-slate-50/70' });

    const patientCell = createEl('td', { className: 'px-5 py-4' });
    patientCell.append(
        createEl('p', { className: 'font-semibold text-slate-800', text: patientUser.name || 'Pasien' }),
        createEl('p', { className: 'mt-0.5 text-xs text-slate-400', text: `NIK ${patient.nik || '-'}` })
    );

    const doctorCell = createEl('td', { className: 'px-5 py-4' });
    doctorCell.append(
        createEl('p', { className: 'font-semibold text-slate-800', text: doctor.name || 'Dokter' }),
        createEl('p', { className: 'mt-0.5 text-xs text-slate-400', text: doctor.specialization || 'Praktik umum' })
    );

    const scheduleCell = createEl('td', {
        className: 'px-5 py-4 text-sm text-slate-600',
        text: formatDateTime(schedule.schedule_date, schedule.start_time, schedule.end_time),
    });

    const statusCell = createEl('td', { className: 'px-5 py-4' });
    statusCell.appendChild(statusBadge(appointment.status));

    const recordCell = createEl('td', { className: 'px-5 py-4' });
    recordCell.appendChild(createEl('span', {
        className: record
            ? 'inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-200'
            : 'inline-flex items-center rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-200',
        text: record ? 'Sudah terisi' : 'Belum terisi',
    }));

    const actionCell = createEl('td', { className: 'px-5 py-4' });
    const actions = createEl('div', { className: 'flex justify-end' });
    actions.appendChild(actionButton(
        record ? 'Update Rekam Medis' : 'Isi Rekam Medis',
        'teal',
        () => openMedicalRecordModal(appointment)
    ));
    actionCell.appendChild(actions);

    row.append(patientCell, doctorCell, scheduleCell, statusCell, recordCell, actionCell);

    return row;
}

function openMedicalRecordModal(appointment) {
    state.medicalTarget = appointment;

    const patient = appointment.patient || {};
    const patientUser = patient.user || {};
    const schedule = appointment.schedule || {};
    const doctor = schedule.doctor || {};
    const record = appointment.medical_record;

    document.getElementById('medicalRecordModalTitle').textContent = record
        ? 'Update Rekam Medis Dasar'
        : 'Input Rekam Medis Dasar';
    document.getElementById('medicalRecordSubtitle').textContent = [
        patientUser.name || 'Pasien',
        doctor.name || 'Dokter',
        formatDateTime(schedule.schedule_date, schedule.start_time, schedule.end_time),
    ].join(' \u00b7 ');

    document.getElementById('medicalSymptoms').value = record?.symptoms || '';
    document.getElementById('medicalVitalSigns').value = record?.vital_signs || '';

    const doctorFields = document.getElementById('medicalDoctorFields');
    const hasDoctorNotes = Boolean(record?.diagnosis || record?.prescription);

    doctorFields.classList.toggle('hidden', !hasDoctorNotes);
    document.getElementById('medicalDiagnosis').textContent = record?.diagnosis || '-';
    document.getElementById('medicalPrescription').textContent = record?.prescription || '-';

    clearAlert('medicalRecordAlert');
    setButtonLoading(document.getElementById('saveMedicalRecordBtn'), false);
    openModal('medicalRecordModal');
}

async function saveMedicalRecord(event) {
    event.preventDefault();

    const form = event.currentTarget;

    if (!form.reportValidity() || !state.medicalTarget) {
        return;
    }

    const button = document.getElementById('saveMedicalRecordBtn');
    const target = state.medicalTarget;
    const record = target.medical_record;
    const payload = {
        symptoms: document.getElementById('medicalSymptoms').value.trim(),
        vital_signs: document.getElementById('medicalVitalSigns').value.trim() || null,
    };

    clearAlert('medicalRecordAlert');
    setButtonLoading(button, true, 'Menyimpan...');

    try {
        const response = record
            ? await apiRequest(`/medical-records/${record.id}`, {
                method: 'PATCH',
                body: payload,
            })
            : await apiRequest('/medical-records', {
                method: 'POST',
                body: {
                    appointment_id: target.id,
                    ...payload,
                },
            });

        showToast(response.message || 'Rekam medis berhasil disimpan.', 'success');
        closeModal('medicalRecordModal');
        state.medicalTarget = null;

        await Promise.all([
            loadQueue(),
            loadRecords(),
        ]);
    } catch (error) {
        showAlert(
            'medicalRecordAlert',
            error.status === 422 ? formatValidationErrors(error) : error.message,
            'error'
        );
    } finally {
        setButtonLoading(button, false);
    }
}

function updateStats() {
    const waiting = state.queue.filter((appointment) => appointment.status === 'CONFIRMED').length;
    const inService = state.queue.filter((appointment) => appointment.status === 'CHECKED_IN').length;
    const recorded = state.records.filter((appointment) => appointment.medical_record).length;

    document.getElementById('statQueueTotal').textContent = String(state.queue.length);
    document.getElementById('statWaiting').textContent = String(waiting);
    document.getElementById('statInService').textContent = String(inService);
    document.getElementById('statRecords').textContent = String(recorded);
}
