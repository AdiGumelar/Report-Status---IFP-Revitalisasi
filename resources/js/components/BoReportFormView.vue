<script setup>
import { ref, computed, watch } from 'vue';
import { useReportStore, calculateSchoolProgress } from '../stores/reportStore';
import SchoolDetailModal from './SchoolDetailModal.vue';
import SearchableSelect from './SearchableSelect.vue';

const {
    state,
    MILESTONES,
    STAGE_STATUSES,
    activeProgramMeta,
    loadReportData,
    setBranchOffice,
    updateSchoolStage,
    showToast,
} = useReportStore();

const activeStageKey = ref('proposal');
const showSummaryModal = ref(false);

const stageForm = ref({
    status: 'belum_mulai',
    tanggalMulai: '',
    tanggalSelesai: '',
    catatan: '',
    subSteps: {},
});

const SUB_STATUS_OPTIONS = [
    { value: 'belum_mulai', shortLabel: 'Belum', icon: 'bi-circle' },
    { value: 'proses', shortLabel: 'Proses', icon: 'bi-arrow-repeat' },
    { value: 'selesai', shortLabel: 'Selesai', icon: 'bi-check-lg' },
    { value: 'kendala', shortLabel: 'Kendala', icon: 'bi-exclamation-triangle-fill' },
];

const schoolsInSelectedBo = computed(() =>
    state.schools.filter(
        (s) => s.program === state.activeProgram && s.boId === state.selectedBoId
    )
);

const boOptions = computed(() =>
    state.branchOffices.map((bo) => ({
        value: bo.id,
        label: `${bo.id} - ${bo.name}`,
        searchText: `${bo.id} ${bo.name} ${bo.am || ''}`,
    }))
);

const schoolOptions = computed(() =>
    schoolsInSelectedBo.value.map((s) => ({
        value: s.id,
        label: s.namaSekolah,
        sublabel: [
            s.npsn ? `NPSN: ${s.npsn}` : null,
            s.jenjang || null,
            s.kota || null,
        ]
            .filter(Boolean)
            .join(' • '),
        searchText: `${s.id} ${s.code || ''} ${s.kecamatan || ''} ${s.desa || ''} ${s.provinsi || ''}`,
    }))
);

const currentSchool = computed(() =>
    schoolsInSelectedBo.value.find((s) => s.id === state.selectedSchoolId) || null
);

const currentSchoolProgress = computed(() =>
    currentSchool.value ? calculateSchoolProgress(currentSchool.value) : null
);

const currentMilestoneIndex = computed(() =>
    MILESTONES.findIndex((m) => m.key === activeStageKey.value)
);

const currentMilestone = computed(
    () => MILESTONES[currentMilestoneIndex.value] || MILESTONES[0]
);

const currentBo = computed(
    () => state.branchOffices.find((b) => b.id === state.selectedBoId) || null
);

const completedSubStepCount = computed(() => {
    const subs = currentMilestone.value.subSteps || [];
    return subs.filter((sub) => stageForm.value.subSteps[sub.key] === 'selesai').length;
});

function buildDefaultSubSteps(milestone, stageData) {
    const result = {};
    (milestone.subSteps || []).forEach((sub) => {
        result[sub.key] =
            stageData.subSteps?.[sub.key] ||
            (stageData.status === 'selesai' ? 'selesai' : 'belum_mulai');
    });
    return result;
}

function syncFormFromSchool() {
    if (!currentSchool.value) return;
    const stageData = currentSchool.value.stages?.[activeStageKey.value] || {};
    stageForm.value = {
        status: stageData.status || 'belum_mulai',
        tanggalMulai: stageData.tanggalMulai || '',
        tanggalSelesai: stageData.tanggalSelesai || '',
        catatan: stageData.catatan || '',
        subSteps: buildDefaultSubSteps(currentMilestone.value, stageData),
    };
}

// School list reloads dynamically on BO/program changes via setBranchOffice / setProgram

watch(
    () => currentSchool.value?.id,
    () => {
        if (currentSchool.value) {
            const prog = calculateSchoolProgress(currentSchool.value);
            activeStageKey.value = prog.activeMilestone.key;
            syncFormFromSchool();
        }
    },
    { immediate: true }
);

watch(activeStageKey, () => {
    syncFormFromSchool();
});

watch(
    () => stageForm.value.tanggalMulai,
    (newStart) => {
        if (newStart && stageForm.value.tanggalSelesai && stageForm.value.tanggalSelesai < newStart) {
            stageForm.value.tanggalSelesai = newStart;
        }
    }
);

function handleEndDateChange() {
    if (
        stageForm.value.tanggalMulai &&
        stageForm.value.tanggalSelesai &&
        stageForm.value.tanggalSelesai < stageForm.value.tanggalMulai
    ) {
        stageForm.value.tanggalSelesai = stageForm.value.tanggalMulai;
        showToast(
            'Tanggal Tidak Valid',
            'Tanggal Selesai tidak boleh sebelum Tanggal Mulai.',
            'warning'
        );
    }
}

function applyAutoDatesForStatus(statusVal) {
    const today = new Date().toISOString().slice(0, 10);
    if (statusVal !== 'belum_mulai' && !stageForm.value.tanggalMulai) {
        stageForm.value.tanggalMulai = today;
    }
    if (statusVal === 'selesai' && !stageForm.value.tanggalSelesai) {
        const start = stageForm.value.tanggalMulai;
        stageForm.value.tanggalSelesai = start && start > today ? start : today;
    }
    if (statusVal !== 'selesai') {
        stageForm.value.tanggalSelesai = '';
    }
}

function setSubStepStatus(subKey, statusVal) {
    stageForm.value.subSteps[subKey] = statusVal;

    const subs = currentMilestone.value.subSteps || [];
    const values = subs.map((s) => stageForm.value.subSteps[s.key] || 'belum_mulai');

    let nextStageStatus = 'belum_mulai';
    if (values.every((v) => v === 'selesai')) {
        nextStageStatus = 'selesai';
    } else if (values.some((v) => v === 'kendala')) {
        nextStageStatus = 'kendala';
    } else if (values.some((v) => v === 'proses' || v === 'selesai')) {
        nextStageStatus = 'proses';
    }

    stageForm.value.status = nextStageStatus;
    applyAutoDatesForStatus(nextStageStatus);
}

function getSubProgressLabel(school, milestone) {
    const stageData = school.stages?.[milestone.key];
    const subs = milestone.subSteps || [];
    if (!stageData || subs.length === 0) {
        return STAGE_STATUSES[stageData?.status || 'belum_mulai'].label;
    }
    const done = subs.filter((sub) => stageData.subSteps?.[sub.key] === 'selesai').length;
    if (stageData.status === 'selesai') {
        return `${subs.length}/${subs.length} Selesai`;
    }
    if (done > 0 || stageData.status === 'proses' || stageData.status === 'kendala') {
        return `${done}/${subs.length} • ${STAGE_STATUSES[stageData.status].label}`;
    }
    return 'Belum Mulai';
}

function goPrevStage() {
    if (currentMilestoneIndex.value > 0) {
        activeStageKey.value = MILESTONES[currentMilestoneIndex.value - 1].key;
    }
}

async function saveCurrentStage(goNext = false) {
    if (!currentSchool.value) return;

    if (
        stageForm.value.tanggalMulai &&
        stageForm.value.tanggalSelesai &&
        stageForm.value.tanggalSelesai < stageForm.value.tanggalMulai
    ) {
        showToast(
            'Tanggal Tidak Valid',
            'Tanggal Selesai tidak boleh lebih awal dari Tanggal Mulai.',
            'warning'
        );
        return;
    }

    const ok = await updateSchoolStage(currentSchool.value.id, activeStageKey.value, {
        status: stageForm.value.status,
        tanggalMulai: stageForm.value.tanggalMulai,
        tanggalSelesai: stageForm.value.tanggalSelesai,
        catatan: stageForm.value.catatan,
        subSteps: { ...stageForm.value.subSteps },
    });

    if (!ok) return;

    showToast(
        'Laporan Tersimpan',
        `${currentSchool.value.namaSekolah} — Tahap "${currentMilestone.value.title}" berhasil disimpan.`
    );

    if (goNext && currentMilestoneIndex.value < MILESTONES.length - 1) {
        activeStageKey.value = MILESTONES[currentMilestoneIndex.value + 1].key;
    }
}

function handleSelectStageFromModal(stageKey) {
    activeStageKey.value = stageKey;
    showSummaryModal.value = false;
}
</script>

<template>
    <div v-if="state.isLoading" class="modern-card p-5 text-center">
        <div class="spinner-border text-program mb-3" role="status">
            <span class="visually-hidden">Memuat...</span>
        </div>
        <div class="fw-semibold">Memuat data BO dan Sekolah...</div>
        <div class="small text-muted">Mohon tunggu sebentar</div>
    </div>

    <div v-else-if="state.loadError && state.branchOffices.length === 0" class="modern-card p-5 text-center">
        <i class="bi bi-wifi-off fs-1 text-danger mb-2 d-block"></i>
        <h6 class="fw-bold">Gagal Memuat Data</h6>
        <p class="text-muted small mb-3">{{ state.loadError }}</p>
        <button type="button" class="btn btn-program rounded-3 px-4" @click="loadReportData(true)">
            <i class="bi bi-arrow-clockwise me-1"></i>Coba Lagi
        </button>
    </div>

    <div v-else class="d-flex flex-column gap-4">
        <!-- BLOK 1: Identitas Branch Office & Sekolah Target -->
        <section class="modern-card p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <span class="badge bg-program-soft rounded-pill px-3 py-1 mb-1">
                        <i :class="activeProgramMeta.icon" class="me-1"></i>
                        {{ activeProgramMeta.name }}
                    </span>
                    <h5 class="fw-bold mb-0">1. Pilih Branch Office &amp; Sekolah Target</h5>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-5">
                    <label class="form-label-clean d-block">Branch Office (BO)</label>
                    <SearchableSelect
                        :model-value="state.selectedBoId"
                        :options="boOptions"
                        placeholder="Pilih Branch Office..."
                        search-placeholder="Cari kode atau nama BO..."
                        empty-text="Branch Office tidak ditemukan"
                        @update:model-value="setBranchOffice"
                    />
                </div>

                <div class="col-md-7">
                    <label class="form-label-clean d-block">Sekolah Target</label>
                    <SearchableSelect
                        v-model="state.selectedSchoolId"
                        :options="schoolOptions"
                        :disabled="!state.selectedBoId || state.isLoadingSchools || schoolsInSelectedBo.length === 0"
                        :placeholder="!state.selectedBoId ? 'Pilih Branch Office terlebih dahulu...' : (state.isLoadingSchools ? 'Memuat daftar sekolah...' : (schoolsInSelectedBo.length === 0 ? 'Belum ada sekolah di BO ini' : 'Pilih Sekolah Target...'))"
                        search-placeholder="Cari nama sekolah, NPSN, jenjang, atau kota..."
                        empty-text="Sekolah tidak ditemukan"
                    />
                </div>
            </div>

            <!-- Strip Info & Progress Sekolah -->
            <div v-if="currentSchool" class="school-summary-strip p-3 mt-3">
                <div class="row g-3 align-items-center">
                    <div class="col-md-6">
                        <div class="fw-bold text-dark">{{ currentSchool.namaSekolah }}</div>
                        <div class="small text-secondary">
                            Update: {{ currentSchool.updatedAt || '-' }}
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="d-flex justify-content-between align-items-center small mb-1">
                            <span class="text-secondary fw-medium">
                                {{ currentSchoolProgress.completedCount }}/{{ MILESTONES.length }} Tahap Selesai
                            </span>
                            <span class="fw-bold text-program">{{ currentSchoolProgress.percent }}%</span>
                        </div>
                        <div class="progress rounded-pill" style="height: 8px;">
                            <div
                                class="progress-bar progress-bar-program rounded-pill"
                                :style="{ width: currentSchoolProgress.percent + '%' }"
                            ></div>
                        </div>
                    </div>
                    <div class="col-md-2 text-md-end">
                        <button
                            type="button"
                            class="btn btn-sm btn-light border rounded-3 w-100 w-md-auto"
                            @click="showSummaryModal = true"
                        >
                            <i class="bi bi-list-check me-1"></i>Ringkasan
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- Empty BO State -->
        <section v-if="!state.selectedBoId" class="modern-card p-5 text-center">
            <i class="bi bi-building fs-1 text-muted mb-2 d-block"></i>
            <h6 class="fw-bold">Pilih Branch Office &amp; Sekolah Target</h6>
            <p class="text-muted small mb-0">
                Silakan pilih Branch Office (BO) dan Sekolah Target pada kolom di atas untuk mulai melihat atau mengisi status report.
            </p>
        </section>

        <!-- Loading Sekolah State -->
        <section v-else-if="state.isLoadingSchools" class="modern-card p-5 text-center">
            <div class="spinner-border text-program mb-2" role="status">
                <span class="visually-hidden">Memuat sekolah...</span>
            </div>
            <div class="small text-muted">Memuat daftar sekolah untuk {{ currentBo?.id }} - {{ currentBo?.name }}...</div>
        </section>

        <!-- Empty Schools in Selected BO -->
        <section v-else-if="schoolsInSelectedBo.length === 0" class="modern-card p-5 text-center">
            <i class="bi bi-building-exclamation fs-1 text-muted mb-2 d-block"></i>
            <h6 class="fw-bold">Belum Ada Sekolah Target di {{ currentBo?.id }} - {{ currentBo?.name }}</h6>
            <p class="text-muted small mb-0">
                Belum ada sekolah target terdaftar untuk program {{ activeProgramMeta.name }} pada Branch Office ini.
            </p>
        </section>

        <!-- Prompt to Pick a School -->
        <section v-else-if="!currentSchool" class="modern-card p-5 text-center">
            <i class="bi bi-search fs-1 text-muted mb-2 d-block"></i>
            <h6 class="fw-bold">Pilih Sekolah Target di {{ currentBo?.id }} - {{ currentBo?.name }}</h6>
            <p class="text-muted small mb-0">
                Tersedia {{ schoolsInSelectedBo.length.toLocaleString('id-ID') }} sekolah untuk program {{ activeProgramMeta.shortName }}. Silakan pilih sekolah pada kolom Sekolah Target di atas.
            </p>
        </section>

        <template v-else>
            <!-- BLOK 2: Horizontal Stepper 6 Tahapan -->
            <section class="modern-card p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h6 class="fw-bold mb-0">2. Pilih Tahapan Progres</h6>
                    <span class="small text-muted">Klik salah satu tahap untuk mengisi rincian status</span>
                </div>

                <div class="stepper-grid">
                    <button
                        v-for="m in MILESTONES"
                        :key="m.key"
                        type="button"
                        class="step-pill-card"
                        :class="{ 'is-selected': activeStageKey === m.key }"
                        @click="activeStageKey = m.key"
                    >
                        <span
                            class="step-number-circle"
                            :class="'step-badge-' + (currentSchool.stages?.[m.key]?.status || 'belum_mulai')"
                        >
                            <i
                                v-if="currentSchool.stages?.[m.key]?.status === 'selesai'"
                                class="bi bi-check-lg"
                            ></i>
                            <i
                                v-else-if="currentSchool.stages?.[m.key]?.status === 'kendala'"
                                class="bi bi-exclamation-lg"
                            ></i>
                            <span v-else>{{ m.step }}</span>
                        </span>

                        <div class="min-w-0">
                            <div class="fw-semibold small text-dark text-truncate">
                                {{ m.shortTitle }}
                            </div>
                            <div class="text-muted text-truncate" style="font-size: 0.72rem;">
                                {{ getSubProgressLabel(currentSchool, m) }}
                            </div>
                        </div>
                    </button>
                </div>
            </section>

            <!-- BLOK 3: Form Detail Tahap Terpilih -->
            <section class="modern-card p-4">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 pb-3 mb-4 border-bottom">
                    <div class="d-flex align-items-center gap-3">
                        <div class="stage-icon-box bg-program-soft">
                            <i :class="currentMilestone.icon"></i>
                        </div>
                        <div>
                            <div class="small fw-bold text-program text-uppercase">
                                Tahap {{ currentMilestone.step }} dari {{ MILESTONES.length }}
                            </div>
                            <h5 class="fw-bold mb-0">{{ currentMilestone.title }}</h5>
                        </div>
                    </div>

                    <span
                        class="status-pill"
                        :class="'status-pill-' + stageForm.status"
                    >
                        <i :class="STAGE_STATUSES[stageForm.status].icon"></i>
                        {{ STAGE_STATUSES[stageForm.status].label }}
                    </span>
                </div>

                <form @submit.prevent="saveCurrentStage(false)">
                    <!-- Rincian Status -->
                    <div class="mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label-clean mb-0">
                                Rincian Status
                            </label>
                            <span class="small text-program fw-semibold">
                                {{ completedSubStepCount }}/{{ currentMilestone.subSteps.length }} Selesai
                            </span>
                        </div>

                        <div class="substep-list">
                            <div
                                v-for="(sub, idx) in currentMilestone.subSteps"
                                :key="sub.key"
                                class="substep-row"
                                :class="'is-' + (stageForm.subSteps[sub.key] || 'belum_mulai')"
                            >
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge text-bg-light border rounded-pill">{{ idx + 1 }}</span>
                                    <span class="small fw-medium text-dark">{{ sub.label }}</span>
                                </div>

                                <div class="substep-btn-group">
                                    <button
                                        v-for="opt in SUB_STATUS_OPTIONS"
                                        :key="opt.value"
                                        type="button"
                                        class="substep-mini-btn"
                                        :class="
                                            (stageForm.subSteps[sub.key] || 'belum_mulai') === opt.value
                                                ? 'active-' + opt.value
                                                : ''
                                        "
                                        @click="setSubStepStatus(sub.key, opt.value)"
                                    >
                                        <i :class="opt.icon"></i>
                                        <span>{{ opt.shortLabel }}</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tanggal Mulai & Tanggal Selesai -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label-clean d-block">Tanggal Mulai</label>
                            <input v-model="stageForm.tanggalMulai" type="date" class="form-control rounded-3" />
                        </div>
                        <div class="col-md-6">
                            <label class="form-label-clean d-block">Tanggal Selesai</label>
                            <input
                                v-model="stageForm.tanggalSelesai"
                                type="date"
                                :min="stageForm.tanggalMulai || undefined"
                                class="form-control rounded-3"
                                @change="handleEndDateChange"
                            />
                        </div>
                    </div>

                    <!-- Catatan -->
                    <div class="mb-4">
                        <label class="form-label-clean d-block">Catatan</label>
                        <textarea
                            v-model="stageForm.catatan"
                            rows="3"
                            class="form-control rounded-3"
                            placeholder="Tuliskan catatan progres atau kendala pada tahap ini..."
                        ></textarea>
                    </div>

                    <!-- Footer Aksi -->
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-3 border-top">
                        <button
                            type="button"
                            class="btn btn-light border rounded-3 px-3"
                            :disabled="currentMilestoneIndex === 0 || state.isSaving"
                            @click="goPrevStage"
                        >
                            <i class="bi bi-arrow-left me-1"></i>Tahap Sebelumnya
                        </button>

                        <div class="d-flex flex-wrap gap-2 ms-auto">
                            <button
                                type="submit"
                                class="btn btn-outline-program rounded-3 px-3"
                                :disabled="state.isSaving"
                            >
                                <span v-if="state.isSaving" class="spinner-border spinner-border-sm me-1"></span>
                                <i v-else class="bi bi-save me-1"></i>Simpan Tahap Ini
                            </button>
                            <button
                                v-if="currentMilestone.step < MILESTONES.length"
                                type="button"
                                class="btn btn-program rounded-3 px-4"
                                :disabled="state.isSaving"
                                @click="saveCurrentStage(true)"
                            >
                                Simpan &amp; Lanjut Tahap {{ currentMilestone.step + 1 }}
                                <i class="bi bi-arrow-right ms-1"></i>
                            </button>
                            <button
                                v-else
                                type="button"
                                class="btn btn-program rounded-3 px-4"
                                :disabled="state.isSaving"
                                @click="saveCurrentStage(false).then(() => { showSummaryModal = true; })"
                            >
                                <i class="bi bi-check2-all me-1"></i>Simpan &amp; Lihat Ringkasan
                            </button>
                        </div>
                    </div>
                </form>
            </section>
        </template>

        <!-- Modal Ringkasan Tahapan -->
        <SchoolDetailModal
            :school="showSummaryModal ? currentSchool : null"
            @close="showSummaryModal = false"
            @select-stage="handleSelectStageFromModal"
        />
    </div>
</template>
