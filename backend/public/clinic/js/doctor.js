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
    appointments: [],
    schedules: [],
    target: null,
};

document.addEventListener('DOMContentLoaded', init);

async function init() {
    initUi();

    try {
        state.user = await guardPage('DOCTOR');
    } catch {
        return;
    }

    const today = getTodayInputValue();
    const dateInput = document.getElementById('doctorDate');

    dateInput.value = today;
    dateInput.min = today;
    document.getElementById('todayLabel').textContent = formatDate(today);

    document.getElementById('refreshDoctorBtn').addEventListener('click', loadAppointments);
    document.getElementById('doctorDate').addEventListener('change', loadAppointments);
    document.getElementById('doctorRecordForm').addEventListener('submit', saveMedicalRecord);

    await loadAppointments();
}

function doctorId() {
    return state.user?.doctor?.id || null;
}

function patientName(appointment) {
    const patient = appointment.patient || {};

    return patient.name || patient.user?.name || 'Pasien';
}

function patientNik(appointment) {
    return appointment.patient?.nik || '-';
}

async function loadAppointments() {
    const button = document.getElementById('refreshDoctorBtn');
    const loading = document.getElementById('doctorLoading');
    const empty = document.getElementById('doctorEmpty');
    const body = document.getElementById('doctorTableBody');
    const date = document.getElementById('doctorDate').value;
    const id = doctorId();

    clearAlert('doctorAlert');
    setButtonLoading(button, true, 'Memuat...');
    loading.classList.remove('hidden');
    empty.classList.add('hidden');
    body.replaceChildren();

    try {
        const scheduleRequest = id
            ? apiRequest(`/schedules?doctor_id=${encodeURIComponent(id)}&date=${encodeURIComponent(date)}`)
                .catch(() => null)
            : Promise.resolve(null);

        const [queueResponse, scheduleResponse] = await Promise.all([
            apiRequest(`/doctor/queues?date=${encodeURIComponent(date)}`),
            scheduleRequest,
        ]);

        state.appointments = Array.isArray(queueResponse?.data?.items)
            ? queueResponse.data.items
            : [];
        state.schedules = Array.isArray(scheduleResponse?.data)
            ? scheduleResponse.data
            : [];

        renderQuotaSummary();
        renderAppointments();
    } catch (error) {
        state.appointments = [];
        state.schedules = [];
        showAlert('doctorAlert', error.message, 'error');
        renderQuotaSummary();
        renderAppointments();
    } finally {
        loading.classList.add('hidden');
        setButtonLoading(button, false);
        updateStats();
    }
}

function quotaScheduleList() {
    const map = new Map();

    state.schedules.forEach((schedule) => {
        map.set(String(schedule.id), {
            id: schedule.id,
            schedule_date: schedule.schedule_date,
            start_time: schedule.start_time,
            end_time: schedule.end_time,
            queue_prefix: schedule.queue_prefix,
            max_quota: schedule.max_quota,
            booked_count: 0,
        });
    });

    state.appointments.forEach((appointment) => {
        const schedule = appointment.schedule;

        if (!schedule) {
            return;
        }

        const key = String(schedule.id);
        const existing = map.get(key);

        if (existing) {
            existing.booked_count += 1;

            return;
        }

        map.set(key, {
            id: schedule.id,
            schedule_date: schedule.schedule_date,
            start_time: schedule.start_time,
            end_time: schedule.end_time,
            queue_prefix: schedule.queue_prefix,
            max_quota: schedule.max_quota,
            booked_count: 1,
        });
    });

    return Array.from(map.values()).sort((a, b) => (
        String(a.start_time || '').localeCompare(String(b.start_time || ''))
    ));
}

function renderQuotaSummary() {
    const container = document.getElementById('doctorQuotaSummary');
    const empty = document.getElementById('doctorQuotaEmpty');
    const schedules = quotaScheduleList();

    container.replaceChildren();

    if (schedules.length === 0) {
        empty.classList.remove('hidden');
        empty.replaceChildren(emptyState(
            'Belum ada slot praktik hari ini',
            'Ringkasan kuota akan tampil setelah resepsionis membuat slot jadwal untuk Anda pada tanggal ini.'
        ));
        document.getElementById('doctorQuotaLabel').textContent = '0 / 0 terisi';

        return;
    }

    empty.classList.add('hidden');

    let totalBooked = 0;
    let totalQuota = 0;

    schedules.forEach((schedule) => {
        const maxQuota = Math.max(1, Number(schedule.max_quota) || 1);
        const bookedCount = Math.max(0, Number(schedule.booked_count) || 0);
        const remaining = Math.max(0, maxQuota - bookedCount);
        const isFull = remaining <= 0;
        const ratio = Math.min(100, Math.round((bookedCount / maxQuota) * 100));

        totalBooked += bookedCount;
        totalQuota += maxQuota;

        const card = createEl('div', {
            className: isFull
                ? 'rounded-2xl border border-rose-200 bg-rose-50/70 p-4'
                : 'rounded-2xl border border-indigo-100 bg-indigo-50/60 p-4',
        });

        const header = createEl('div', { className: 'flex items-start justify-between gap-2' });
        const headerText = createEl('div');

        headerText.append(
            createEl('p', {
                className: 'text-sm font-extrabold tracking-tight text-slate-900',
                text: `${formatTime(schedule.start_time)} - ${formatTime(schedule.end_time)}`,
            }),
            createEl('p', {
                className: 'mt-0.5 text-[11px] font-medium text-slate-500',
                text: `Prefix ${schedule.queue_prefix || 'A'} \u00b7 ${formatDate(schedule.schedule_date, false)}`,
            })
        );

        header.append(
            headerText,
            createEl('span', {
                className: isFull
                    ? 'inline-flex items-center rounded-full bg-rose-100 px-2.5 py-1 text-[11px] font-bold text-rose-700 ring-1 ring-inset ring-rose-200'
                    : 'inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-1 text-[11px] font-bold text-emerald-700 ring-1 ring-inset ring-emerald-200',
                text: isFull ? 'Penuh' : `Sisa ${remaining}`,
            })
        );

        const progressTrack = createEl('div', {
            className: 'mt-3 h-1.5 w-full overflow-hidden rounded-full bg-white/80 ring-1 ring-inset ring-slate-200/70',
        });
        const progressFill = createEl('div', {
            className: isFull
                ? 'h-full rounded-full bg-rose-500 transition-all'
                : 'h-full rounded-full bg-indigo-600 transition-all',
        });
        progressFill.style.width = `${ratio}%`;
        progressTrack.appendChild(progressFill);

        const footer = createEl('div', {
            className: 'mt-2 flex items-center justify-between gap-2 text-[11px] font-semibold',
        });
        footer.append(
            createEl('span', {
                className: isFull ? 'text-rose-700' : 'text-indigo-700',
                text: `${bookedCount} / ${maxQuota} terisi`,
            }),
            createEl('span', {
                className: 'font-mono text-slate-500',
                text: schedule.queue_prefix || 'A',
            })
        );

        card.append(header, progressTrack, footer);
        container.appendChild(card);
    });

    document.getElementById('doctorQuotaLabel').textContent = `${totalBooked} / ${totalQuota} terisi`;
}

function renderAppointments() {
    const body = document.getElementById('doctorTableBody');
    const empty = document.getElementById('doctorEmpty');

    body.replaceChildren();

    if (state.appointments.length === 0) {
        empty.classList.remove('hidden');
        empty.replaceChildren(emptyState(
            'Belum ada antrean pasien',
            'Antrean pasien akan muncul di sini setelah ada reservasi pada jadwal praktik Anda di tanggal ini.'
        ));
        return;
    }

    empty.classList.add('hidden');

    state.appointments.forEach((appointment) => {
        body.appendChild(createAppointmentRow(appointment));
    });
}

function createAppointmentRow(appointment) {
    const patient = appointment.patient || {};
    const schedule = appointment.schedule || {};
    const record = appointment.medical_record;
    const canExamine = appointment.status === 'CHECKED_IN' || appointment.status === 'COMPLETED';

    const row = createEl('tr', { className: 'align-top transition hover:bg-slate-50/70' });

    const queueCell = createEl('td', { className: 'px-5 py-4' });
    queueCell.appendChild(createEl('span', {
        className: 'inline-flex items-center rounded-lg bg-indigo-50 px-2.5 py-1 font-mono text-sm font-extrabold text-indigo-700 ring-1 ring-inset ring-indigo-200',
        text: appointment.queue_number || '-',
    }));

    const patientCell = createEl('td', { className: 'px-5 py-4' });
    patientCell.append(
        createEl('p', { className: 'font-semibold text-slate-800', text: patientName(appointment) }),
        createEl('p', { className: 'mt-0.5 text-xs text-slate-400', text: `NIK ${patientNik(appointment)}` })
    );

    if (patient.phone) {
        patientCell.appendChild(createEl('p', { className: 'mt-0.5 text-xs text-slate-400', text: patient.phone }));
    }

    if (appointment.notes) {
        patientCell.appendChild(createEl('p', {
            className: 'mt-1 max-w-[220px] text-xs leading-5 text-slate-500',
            text: appointment.notes,
        }));
    }

    const scheduleCell = createEl('td', { className: 'px-5 py-4' });
    scheduleCell.append(
        createEl('p', {
            className: 'text-sm font-semibold text-slate-700',
            text: `${formatDate(schedule.schedule_date, false)} \u00b7 ${formatTime(schedule.start_time)} - ${formatTime(schedule.end_time)}`,
        }),
        createEl('p', { className: 'mt-0.5 font-mono text-xs text-slate-400', text: appointment.booking_code || '-' })
    );

    const statusCell = createEl('td', { className: 'px-5 py-4' });
    statusCell.appendChild(statusBadge(appointment.status));

    const recordCell = createEl('td', { className: 'px-5 py-4' });
    const examinationLabel = record
        ? 'Sudah diperiksa'
        : (canExamine ? 'Belum diperiksa' : 'Menunggu check-in');
    const examinationStyle = record
        ? 'inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-200'
        : (canExamine
            ? 'inline-flex items-center rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-200'
            : 'inline-flex items-center rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-200');

    recordCell.appendChild(createEl('span', {
        className: examinationStyle,
        text: examinationLabel,
    }));

    const actionCell = createEl('td', { className: 'px-5 py-4' });
    const actions = createEl('div', { className: 'flex justify-end' });
    const button = createEl('button', {
        className: canExamine
            ? 'rounded-lg bg-indigo-700 px-3.5 py-2 text-xs font-bold text-white transition hover:bg-indigo-800 focus:outline-none focus:ring-4 focus:ring-indigo-500/30'
            : 'cursor-not-allowed rounded-lg bg-slate-100 px-3.5 py-2 text-xs font-bold text-slate-400 ring-1 ring-inset ring-slate-200',
        text: canExamine
            ? (record ? 'Update Rekam Medis' : 'Isi Rekam Medis')
            : 'Menunggu Check-in',
        attrs: { type: 'button' },
    });

    button.disabled = !canExamine;

    if (canExamine) {
        button.addEventListener('click', () => openRecordModal(appointment));
    }

    actions.appendChild(button);
    actionCell.appendChild(actions);

    row.append(queueCell, patientCell, scheduleCell, statusCell, recordCell, actionCell);

    return row;
}

function openRecordModal(appointment) {
    state.target = appointment;

    const schedule = appointment.schedule || {};
    const record = appointment.medical_record;

    document.getElementById('doctorRecordTitle').textContent = record
        ? 'Update Rekam Medis'
        : 'Input Rekam Medis';
    document.getElementById('doctorRecordSubtitle').textContent = [
        `${appointment.queue_number ? `Antrean ${appointment.queue_number} \u00b7 ` : ''}${patientName(appointment)}`,
        formatDateTime(schedule.schedule_date, schedule.start_time, schedule.end_time),
    ].join(' \u00b7 ');

    document.getElementById('doctorSymptoms').value = record?.symptoms || '';
    document.getElementById('doctorVitalSigns').value = record?.vital_signs || '';
    document.getElementById('doctorDiagnosis').value = record?.diagnosis || '';
    document.getElementById('doctorPrescription').value = record?.prescription || '';

    clearAlert('doctorRecordAlert');
    setButtonLoading(document.getElementById('saveDoctorRecordBtn'), false);
    openModal('doctorRecordModal');
}

async function saveMedicalRecord(event) {
    event.preventDefault();

    const form = event.currentTarget;

    if (!form.reportValidity() || !state.target) {
        return;
    }

    const button = document.getElementById('saveDoctorRecordBtn');
    const target = state.target;
    const record = target.medical_record;
    const payload = {
        symptoms: document.getElementById('doctorSymptoms').value.trim(),
        vital_signs: document.getElementById('doctorVitalSigns').value.trim() || null,
        diagnosis: document.getElementById('doctorDiagnosis').value.trim() || null,
        prescription: document.getElementById('doctorPrescription').value.trim() || null,
    };

    clearAlert('doctorRecordAlert');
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
        closeModal('doctorRecordModal');
        state.target = null;

        await loadAppointments();
    } catch (error) {
        showAlert(
            'doctorRecordAlert',
            error.status === 422 ? formatValidationErrors(error) : error.message,
            'error'
        );
    } finally {
        setButtonLoading(button, false);
    }
}

function updateStats() {
    const schedules = quotaScheduleList();
    const totalBooked = state.appointments.length;
    const totalQuota = schedules.reduce((sum, schedule) => sum + Math.max(0, Number(schedule.max_quota) || 0), 0);
    const checkedIn = state.appointments.filter((appointment) => appointment.status === 'CHECKED_IN').length;
    const completed = state.appointments.filter((appointment) => appointment.status === 'COMPLETED').length;
    const recorded = state.appointments.filter((appointment) => appointment.medical_record).length;

    document.getElementById('statTotal').textContent = `${totalBooked} / ${totalQuota}`;
    document.getElementById('statCheckedIn').textContent = String(checkedIn);
    document.getElementById('statCompleted').textContent = String(completed);
    document.getElementById('statRecords').textContent = String(recorded);
}
