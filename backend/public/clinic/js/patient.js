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
    schedules: [],
    history: [],
    selectedSchedule: null,
};

document.addEventListener('DOMContentLoaded', init);

async function init() {
    initUi();

    try {
        state.user = await guardPage('PATIENT');
    } catch {
        return;
    }

    const today = getTodayInputValue();
    const dateInput = document.getElementById('scheduleDate');

    dateInput.value = today;
    dateInput.min = today;
    document.getElementById('todayLabel').textContent = formatDate(today);

    bindTabs();
    bindBookingControls();
    bindHistoryControls();
    bindBookingModal();

    await Promise.all([
        loadDoctors(),
        loadHistory(),
    ]);
}

function bindTabs() {
    document.querySelectorAll('[data-patient-tab]').forEach((button) => {
        button.addEventListener('click', () => setActiveTab(button.dataset.patientTab));
    });
}

function setActiveTab(tabName) {
    document.querySelectorAll('[data-patient-tab]').forEach((button) => {
        const active = button.dataset.patientTab === tabName;

        button.setAttribute('aria-selected', String(active));
        button.className = active
            ? 'rounded-xl bg-white px-4 py-2.5 text-sm font-bold text-emerald-700 shadow-sm ring-1 ring-slate-200'
            : 'rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-500 transition hover:bg-white hover:text-slate-700';
    });

    document.querySelectorAll('[data-patient-panel]').forEach((panel) => {
        panel.classList.toggle('hidden', panel.dataset.patientPanel !== tabName);
    });
}

function bindBookingControls() {
    document.getElementById('searchSlotsBtn').addEventListener('click', loadSchedules);

    document.getElementById('doctorSelect').addEventListener('change', () => {
        if (document.getElementById('doctorSelect').value) {
            loadSchedules();
        } else {
            state.schedules = [];
            renderSchedules();
            updateStats();
        }
    });

    document.getElementById('scheduleDate').addEventListener('change', () => {
        if (document.getElementById('doctorSelect').value) {
            loadSchedules();
        }
    });
}

function bindHistoryControls() {
    document.getElementById('refreshHistoryBtn').addEventListener('click', loadHistory);
    document.getElementById('historyStatus').addEventListener('change', loadHistory);
}

function bindBookingModal() {
    document.getElementById('confirmBookingBtn').addEventListener('click', submitBooking);
}

async function loadDoctors() {
    const select = document.getElementById('doctorSelect');

    try {
        const response = await apiRequest('/doctors');
        state.doctors = Array.isArray(response?.data) ? response.data : [];

        select.replaceChildren();
        select.appendChild(createEl('option', { text: 'Pilih dokter', attrs: { value: '' } }));

        state.doctors.forEach((doctor) => {
            const name = doctor.name || doctor.user?.name || `Dokter #${doctor.id}`;
            const specialization = doctor.specialization ? ` - ${doctor.specialization}` : '';

            select.appendChild(createEl('option', {
                text: `${name}${specialization}`,
                attrs: { value: doctor.id },
            }));
        });
    } catch (error) {
        select.replaceChildren(createEl('option', {
            text: 'Gagal memuat daftar dokter',
            attrs: { value: '' },
        }));
        showAlert('bookingAlert', error.message, 'error');
    }
}

async function loadSchedules() {
    const doctorId = document.getElementById('doctorSelect').value;
    const date = document.getElementById('scheduleDate').value;
    const button = document.getElementById('searchSlotsBtn');
    const grid = document.getElementById('slotGrid');
    const loading = document.getElementById('slotLoading');
    const empty = document.getElementById('slotEmpty');
    const subtitle = document.getElementById('slotSubtitle');

    clearAlert('bookingAlert');

    if (!doctorId) {
        showAlert('bookingAlert', 'Silakan pilih dokter terlebih dahulu.', 'info');
        state.schedules = [];
        renderSchedules();
        updateStats();
        return;
    }

    if (!date) {
        showAlert('bookingAlert', 'Silakan pilih tanggal kunjungan.', 'info');
        return;
    }

    const doctor = state.doctors.find((item) => String(item.id) === String(doctorId));
    const doctorName = doctor?.name || doctor?.user?.name || 'Dokter';
    subtitle.textContent = `${doctorName} \u00b7 ${formatDate(date)}`;

    setButtonLoading(button, true, 'Mencari...');
    loading.classList.remove('hidden');
    empty.classList.add('hidden');
    grid.replaceChildren();

    try {
        const response = await apiRequest(
            `/schedules?doctor_id=${encodeURIComponent(doctorId)}&date=${encodeURIComponent(date)}`
        );

        state.schedules = Array.isArray(response?.data) ? response.data : [];
        renderSchedules();
    } catch (error) {
        state.schedules = [];
        renderSchedules();
        showAlert('bookingAlert', error.message, 'error');
    } finally {
        loading.classList.add('hidden');
        setButtonLoading(button, false);
        updateStats();
    }
}

function scheduleQuota(schedule) {
    const maxQuota = Math.max(0, Number(schedule?.max_quota) || 0);
    const bookedCount = Math.max(0, Number(schedule?.booked_count) || 0);
    const hasRemaining = schedule?.remaining_quota !== null
        && schedule?.remaining_quota !== undefined
        && schedule?.remaining_quota !== '';
    const remainingQuota = hasRemaining
        ? Math.max(0, Number(schedule.remaining_quota) || 0)
        : Math.max(0, maxQuota - bookedCount);
    const isFull = schedule?.is_full === true || remainingQuota <= 0;

    return { maxQuota, bookedCount, remainingQuota, isFull };
}

function renderSchedules() {
    const grid = document.getElementById('slotGrid');
    const empty = document.getElementById('slotEmpty');

    grid.replaceChildren();

    if (state.schedules.length === 0) {
        empty.classList.remove('hidden');
        empty.replaceChildren(emptyState(
            'Tidak ada slot tersedia',
            'Semua slot pada dokter dan tanggal ini mungkin sudah dipesan, ditutup, atau sudah terlewat. Coba pilih tanggal lain.'
        ));
        return;
    }

    empty.classList.add('hidden');

    state.schedules.forEach((schedule) => {
        const quota = scheduleQuota(schedule);
        const card = createEl('article', {
            className: 'group flex flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-emerald-200 hover:shadow-lg hover:shadow-emerald-900/5',
        });

        const top = createEl('div', { className: 'flex items-start justify-between gap-3' });
        const timeBlock = createEl('div');
        timeBlock.append(
            createEl('p', {
                className: 'text-2xl font-extrabold tracking-tight text-slate-900',
                text: `${formatTime(schedule.start_time)} - ${formatTime(schedule.end_time)}`,
            }),
            createEl('p', {
                className: 'mt-1 text-xs font-medium text-slate-400',
                text: formatDate(schedule.schedule_date, false),
            })
        );

        const badge = quota.isFull
            ? createEl('span', {
                className: 'inline-flex items-center rounded-full bg-rose-100 px-2.5 py-1 text-xs font-bold text-rose-700 ring-1 ring-inset ring-rose-200',
                text: 'Antrean Penuh',
            })
            : statusBadge(schedule.status || 'AVAILABLE');

        top.append(timeBlock, badge);

        const doctorBlock = createEl('div', { className: 'mt-4 border-t border-slate-100 pt-4' });
        doctorBlock.append(
            createEl('p', {
                className: 'text-sm font-bold text-slate-800',
                text: schedule.doctor?.name || 'Dokter',
            }),
            createEl('p', {
                className: 'mt-0.5 text-xs text-slate-500',
                text: schedule.doctor?.specialization || 'Praktik umum',
            })
        );

        const quotaBlock = createEl('div', {
            className: quota.isFull
                ? 'mt-4 rounded-xl border border-rose-100 bg-rose-50/70 px-3.5 py-3'
                : 'mt-4 rounded-xl border border-emerald-100 bg-emerald-50/60 px-3.5 py-3',
        });
        const quotaHeader = createEl('div', { className: 'flex items-center justify-between gap-2' });
        quotaBlock.appendChild(quotaHeader);
        quotaHeader.append(
            createEl('p', {
                className: quota.isFull
                    ? 'text-xs font-bold text-rose-700'
                    : 'text-xs font-bold text-emerald-800',
                text: quota.isFull
                    ? 'Antrean penuh'
                    : `Tersisa ${quota.remainingQuota} dari ${quota.maxQuota} antrean`,
            }),
            createEl('span', {
                className: 'font-mono text-[11px] font-semibold text-slate-500',
                text: `${quota.bookedCount} / ${quota.maxQuota}`,
            })
        );

        const progressTrack = createEl('div', {
            className: quota.isFull
                ? 'mt-2 h-1.5 w-full overflow-hidden rounded-full bg-white/80 ring-1 ring-inset ring-rose-100'
                : 'mt-2 h-1.5 w-full overflow-hidden rounded-full bg-white/80 ring-1 ring-inset ring-emerald-100',
        });
        const progressFill = createEl('div', {
            className: quota.isFull
                ? 'h-full rounded-full bg-rose-500 transition-all'
                : 'h-full rounded-full bg-emerald-500 transition-all',
        });
        progressFill.style.width = quota.maxQuota > 0
            ? `${Math.min(100, Math.round((quota.bookedCount / quota.maxQuota) * 100))}%`
            : '0%';
        progressTrack.appendChild(progressFill);

        quotaBlock.append(progressTrack);

        const button = createEl('button', {
            className: quota.isFull
                ? 'mt-4 inline-flex w-full cursor-not-allowed items-center justify-center gap-2 rounded-xl bg-slate-100 px-4 py-2.5 text-sm font-bold text-slate-400 ring-1 ring-inset ring-slate-200'
                : 'mt-4 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-50 px-4 py-2.5 text-sm font-bold text-emerald-700 transition group-hover:bg-emerald-600 group-hover:text-white focus:outline-none focus:ring-4 focus:ring-emerald-500/20',
            text: 'Ambil Antrean',
            attrs: { type: 'button' },
        });

        button.disabled = quota.isFull;
        button.setAttribute('aria-disabled', String(quota.isFull));

        if (!quota.isFull) {
            button.addEventListener('click', () => openBookingModal(schedule));
        }

        card.append(top, doctorBlock, quotaBlock, button);
        grid.appendChild(card);
    });
}

function openBookingModal(schedule) {
    state.selectedSchedule = schedule;

    const quota = scheduleQuota(schedule);
    const isFull = quota.isFull;
    const badge = document.getElementById('bookingSlotBadge');
    const quotaLabel = document.getElementById('bookingQuota');
    const confirmButton = document.getElementById('confirmBookingBtn');

    document.getElementById('bookingDoctor').textContent = schedule.doctor?.name || 'Dokter';
    document.getElementById('bookingSpecialization').textContent = schedule.doctor?.specialization || 'Praktik umum';
    document.getElementById('bookingDate').textContent = formatDate(schedule.schedule_date);
    document.getElementById('bookingTime').textContent = `${formatTime(schedule.start_time)} - ${formatTime(schedule.end_time)}`;
    document.getElementById('bookingNotes').value = '';

    badge.textContent = isFull ? 'Antrean Penuh' : 'Slot tersedia';
    badge.className = isFull
        ? 'inline-flex items-center rounded-full bg-rose-100 px-2.5 py-1 text-xs font-bold text-rose-700 ring-1 ring-inset ring-rose-200'
        : 'inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-bold text-emerald-700 ring-1 ring-inset ring-emerald-200';

    quotaLabel.textContent = isFull
        ? '0 tersisa — antrean penuh'
        : `${quota.remainingQuota} dari ${quota.maxQuota} antrean tersisa`;
    quotaLabel.className = isFull
        ? 'text-sm font-extrabold text-rose-600'
        : 'text-sm font-extrabold text-emerald-700';

    clearAlert('bookingModalAlert');
    setButtonLoading(confirmButton, false);
    confirmButton.disabled = isFull;
    confirmButton.classList.toggle('cursor-not-allowed', isFull);
    confirmButton.classList.toggle('opacity-60', isFull);
    openModal('bookingModal');
}

async function submitBooking() {
    const button = document.getElementById('confirmBookingBtn');

    if (button.disabled || !state.selectedSchedule) {
        return;
    }

    const notes = document.getElementById('bookingNotes').value.trim();

    clearAlert('bookingModalAlert');
    setButtonLoading(button, true, 'Memproses...');

    try {
        const response = await apiRequest('/appointments', {
            method: 'POST',
            body: {
                schedule_id: state.selectedSchedule.id,
                notes: notes || null,
            },
        });

        const queueNumber = response?.data?.queue_number;
        const successMessage = queueNumber
            ? `Reservasi berhasil. Nomor antrean Anda ${queueNumber}.`
            : (response.message || 'Reservasi jadwal berhasil dibuat.');

        showToast(successMessage, 'success');
        closeModal('bookingModal');
        state.selectedSchedule = null;

        await Promise.all([
            loadSchedules(),
            loadHistory(),
        ]);
    } catch (error) {
        if (error.status === 409) {
            const message = error.message || 'Maaf, kuota antrean dokter untuk jadwal ini sudah penuh.';

            showToast(message, 'error', 8000);
            closeModal('bookingModal');
            state.selectedSchedule = null;

            await Promise.all([
                loadSchedules(),
                loadHistory(),
            ]);

            showAlert('bookingAlert', message, 'error');
        } else if (error.status === 422) {
            showAlert('bookingModalAlert', formatValidationErrors(error), 'error');
        } else {
            showAlert('bookingModalAlert', error.message, 'error');
        }
    } finally {
        setButtonLoading(button, false);
        button.disabled = false;
    }
}

async function loadHistory() {
    const button = document.getElementById('refreshHistoryBtn');
    const status = document.getElementById('historyStatus').value;
    const loading = document.getElementById('historyLoading');
    const list = document.getElementById('historyList');
    const empty = document.getElementById('historyEmpty');
    const params = new URLSearchParams({ per_page: '50' });

    if (status) {
        params.set('status', status);
    }

    clearAlert('historyAlert');
    setButtonLoading(button, true, 'Memuat...');
    loading.classList.remove('hidden');
    empty.classList.add('hidden');
    list.replaceChildren();

    try {
        const response = await apiRequest(`/appointments?${params.toString()}`);
        state.history = Array.isArray(response?.data?.items) ? response.data.items : [];
        renderHistory();
    } catch (error) {
        state.history = [];
        showAlert('historyAlert', error.message, 'error');
        renderHistory();
    } finally {
        loading.classList.add('hidden');
        setButtonLoading(button, false);
        updateStats();
    }
}

function renderHistory() {
    const list = document.getElementById('historyList');
    const empty = document.getElementById('historyEmpty');

    list.replaceChildren();

    if (state.history.length === 0) {
        empty.classList.remove('hidden');
        empty.replaceChildren(emptyState(
            'Belum ada reservasi',
            'Reservasi yang Anda buat akan muncul di sini beserta kode booking dan status kunjungannya.'
        ));
        return;
    }

    empty.classList.add('hidden');

    state.history.forEach((appointment) => {
        list.appendChild(createHistoryCard(appointment));
    });
}

function createHistoryCard(appointment) {
    const card = createEl('article', {
        className: 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6',
    });

    const header = createEl('div', { className: 'flex flex-col justify-between gap-3 sm:flex-row sm:items-start' });
    const codeBlock = createEl('div');
    codeBlock.append(
        createEl('p', { className: 'text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400', text: 'Kode Booking' }),
        createEl('p', { className: 'mt-1 font-mono text-lg font-bold tracking-tight text-slate-900', text: appointment.booking_code || '-' })
    );

    const headerRight = createEl('div', { className: 'flex flex-wrap items-center gap-2 sm:justify-end' });
    const queueBadge = createEl('div', {
        className: 'flex items-center gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-2.5',
    });
    queueBadge.append(
        createEl('span', {
            className: 'text-[10px] font-bold uppercase tracking-[0.16em] text-emerald-600',
            text: 'Nomor Antrean',
        }),
        createEl('span', {
            className: 'font-mono text-2xl font-extrabold leading-none tracking-tight text-emerald-700',
            text: appointment.queue_number || '-',
        })
    );
    headerRight.append(queueBadge, statusBadge(appointment.status));

    header.append(codeBlock, headerRight);

    const body = createEl('div', { className: 'mt-5 grid gap-4 border-t border-slate-100 pt-5 sm:grid-cols-2' });
    const schedule = appointment.schedule || {};

    body.append(
        createInfoBlock('Dokter', schedule.doctor?.name || '-', schedule.doctor?.specialization || ''),
        createInfoBlock(
            'Jadwal',
            formatDateTime(schedule.schedule_date, schedule.start_time, schedule.end_time),
            schedule.schedule_date ? formatDate(schedule.schedule_date) : ''
        )
    );

    card.append(header, body);

    if (appointment.notes) {
        const notes = createEl('div', { className: 'mt-4 rounded-xl bg-slate-50 px-4 py-3' });
        notes.append(
            createEl('p', { className: 'text-[11px] font-semibold uppercase tracking-wide text-slate-400', text: 'Catatan' }),
            createEl('p', { className: 'mt-1 text-sm leading-6 text-slate-600', text: appointment.notes })
        );
        card.appendChild(notes);
    }

    if (appointment.medical_record) {
        card.appendChild(createMedicalRecordSummary(appointment.medical_record));
    }

    if (appointment.status === 'CONFIRMED') {
        const actions = createEl('div', { className: 'mt-5 flex justify-end border-t border-slate-100 pt-4' });
        const cancelButton = createEl('button', {
            className: 'inline-flex items-center gap-2 rounded-xl border border-rose-200 bg-white px-4 py-2.5 text-sm font-semibold text-rose-600 transition hover:bg-rose-50 focus:outline-none focus:ring-4 focus:ring-rose-500/10',
            text: 'Batalkan Reservasi',
            attrs: { type: 'button' },
        });

        cancelButton.addEventListener('click', () => cancelAppointment(appointment, cancelButton));
        actions.appendChild(cancelButton);
        card.appendChild(actions);
    }

    return card;
}

function createInfoBlock(label, value, subvalue = '') {
    const block = createEl('div');
    block.append(
        createEl('p', { className: 'text-[11px] font-semibold uppercase tracking-wide text-slate-400', text: label }),
        createEl('p', { className: 'mt-1 text-sm font-semibold text-slate-800', text: value || '-' })
    );

    if (subvalue) {
        block.appendChild(createEl('p', { className: 'mt-0.5 text-xs text-slate-400', text: subvalue }));
    }

    return block;
}

function createMedicalRecordSummary(record) {
    const wrapper = createEl('details', { className: 'mt-4 rounded-xl border border-emerald-100 bg-emerald-50/60 px-4 py-3' });
    const summary = createEl('summary', {
        className: 'cursor-pointer text-sm font-bold text-emerald-800',
        text: 'Ringkasan Rekam Medis Dasar',
    });

    const content = createEl('div', { className: 'mt-3 grid gap-3 border-t border-emerald-100 pt-3 sm:grid-cols-2' });
    content.append(
        createInfoBlock('Keluhan', record.symptoms || '-'),
        createInfoBlock('Tanda vital', record.vital_signs || '-')
    );

    if (record.diagnosis) {
        content.appendChild(createInfoBlock('Diagnosis', record.diagnosis));
    }

    if (record.prescription) {
        content.appendChild(createInfoBlock('Resep / tindakan', record.prescription));
    }

    wrapper.append(summary, content);

    return wrapper;
}

async function cancelAppointment(appointment, button) {
    const confirmed = window.confirm(
        `Batalkan reservasi ${appointment.booking_code}? Slot akan dikembalikan ke status tersedia.`
    );

    if (!confirmed) {
        return;
    }

    clearAlert('historyAlert');
    setButtonLoading(button, true, 'Membatalkan...');

    try {
        const response = await apiRequest(`/appointments/${appointment.id}/cancel`, {
            method: 'PATCH',
        });

        showToast(response.message || 'Reservasi berhasil dibatalkan.', 'success');
        await Promise.all([
            loadHistory(),
            document.getElementById('doctorSelect').value ? loadSchedules() : Promise.resolve(),
        ]);
    } catch (error) {
        showAlert(
            'historyAlert',
            error.status === 422 ? formatValidationErrors(error) : error.message,
            'error'
        );
    } finally {
        setButtonLoading(button, false);
    }
}

function updateStats() {
    const active = state.history.filter((item) => item.status === 'CONFIRMED' || item.status === 'CHECKED_IN').length;
    const completed = state.history.filter((item) => item.status === 'COMPLETED').length;
    const openSlots = state.schedules.filter((schedule) => !scheduleQuota(schedule).isFull).length;

    document.getElementById('statAvailableSlots').textContent = String(openSlots);
    document.getElementById('statActiveAppointments').textContent = String(active);
    document.getElementById('statCompletedAppointments').textContent = String(completed);
}
