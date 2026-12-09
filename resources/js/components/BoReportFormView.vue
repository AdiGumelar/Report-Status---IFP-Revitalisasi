<script setup>
import { ref, computed, watch } from 'vue';
import { useReportStore, calculateSchoolProgress } from '../stores/reportStore';
import SchoolDetailModal from './SchoolDetailModal.vue';
import SearchableSelect from './SearchableSelect.vue';

const {
    state,
    REPORT_QUESTIONS,
    ANSWER_OPTIONS,
    ANSWER_META,
    STAGE_STATUSES,
    activeProgramMeta,
    loadReportData,
    setBranchOffice,
    updateSchoolReport,
    showToast,
} = useReportStore();

const showSummaryModal = ref(false);

const reportForm = ref({
    status: 'belum_mulai',
    answers: {},
});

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

const currentBo = computed(
    () => state.branchOffices.find((b) => b.id === state.selectedBoId) || null
);

const completedQuestionCount = computed(() =>
    REPORT_QUESTIONS.filter((q) => reportForm.value.answers[q.key] === 'Sudah').length
);

function buildDefaultAnswers(reportData) {
    const result = {};
    REPORT_QUESTIONS.forEach((q) => {
        result[q.key] = reportData?.answers?.[q.key] || 'Belum';
    });
    return result;
}

function computeSummaryStatus(answers) {
    const values = REPORT_QUESTIONS.map((q) => answers[q.key] || 'Belum');
    if (values.every((v) => v === 'Sudah')) return 'selesai';
    if (values.some((v) => v === 'Kendala')) return 'kendala';
    if (values.some((v) => v === 'Proses' || v === 'Sudah')) return 'proses';
    return 'belum_mulai';
}

function syncFormFromSchool() {
    if (!currentSchool.value) return;
    const reportData = currentSchool.value.report || {};
    const answers = buildDefaultAnswers(reportData);
    reportForm.value = {
        status: reportData.status || computeSummaryStatus(answers),
        answers,
    };
}

watch(
    () => currentSchool.value?.id,
    () => {
        if (currentSchool.value) {
            syncFormFromSchool();
        }
    },
    { immediate: true }
);

function setAnswer(questionKey, answerValue) {
    reportForm.value.answers[questionKey] = answerValue;
    reportForm.value.status = computeSummaryStatus(reportForm.value.answers);
}

function getAnswerStatusClass(answerValue) {
    return ANSWER_META[answerValue]?.statusKey || 'belum_mulai';
}

async function saveReport(openSummary = false) {
    if (!currentSchool.value) return;

    const ok = await updateSchoolReport(currentSchool.value.id, {
        answers: { ...reportForm.value.answers },
    });

    if (!ok) return;

    syncFormFromSchool();
    showToast(
        'Laporan Tersimpan',
        `Status progres "${currentSchool.value.namaSekolah}" berhasil disimpan.`
    );

    if (openSummary) {
        showSummaryModal.value = true;
    }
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
                                {{ currentSchoolProgress.completedCount }}/{{ REPORT_QUESTIONS.length }} Sudah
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

        <!-- BLOK 2: Form Checklist 6 Pertanyaan -->
        <section v-else class="modern-card p-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 pb-3 mb-4 border-bottom">
                <div class="d-flex align-items-center gap-3">
                    <div class="stage-icon-box bg-program-soft">
                        <i class="bi bi-clipboard2-check"></i>
                    </div>
                    <div>
                        <div class="small fw-bold text-program text-uppercase">
                            Status Report Sekolah
                        </div>
                        <h5 class="fw-bold mb-0">2. Pilih Jawaban Status Sekolah</h5>
                    </div>
                </div>

                <span
                    class="status-pill"
                    :class="'status-pill-' + reportForm.status"
                >
                    <i :class="STAGE_STATUSES[reportForm.status].icon"></i>
                    {{ STAGE_STATUSES[reportForm.status].label }}
                </span>
            </div>

            <form @submit.prevent="saveReport(false)">
                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="form-label-clean mb-0">
                            Daftar Pertanyaan Progres ({{ REPORT_QUESTIONS.length }} Item)
                        </label>
                        <span class="small text-program fw-semibold">
                            {{ completedQuestionCount }}/{{ REPORT_QUESTIONS.length }} Sudah
                        </span>
                    </div>

                    <div class="substep-list">
                        <div
                            v-for="q in REPORT_QUESTIONS"
                            :key="q.key"
                            class="substep-row"
                            :class="'is-' + getAnswerStatusClass(reportForm.answers[q.key] || 'Belum')"
                        >
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge text-bg-light border rounded-pill">{{ q.step }}</span>
                                <span class="small fw-medium text-dark">{{ q.label }}</span>
                            </div>

                            <div class="substep-btn-group">
                                <button
                                    v-for="opt in ANSWER_OPTIONS"
                                    :key="opt.value"
                                    type="button"
                                    class="substep-mini-btn"
                                    :class="
                                        (reportForm.answers[q.key] || 'Belum') === opt.value
                                            ? 'active-' + opt.statusKey
                                            : ''
                                    "
                                    @click="setAnswer(q.key, opt.value)"
                                >
                                    <i :class="opt.icon"></i>
                                    <span>{{ opt.label }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Footer Aksi -->
                <div class="d-flex flex-wrap justify-content-end gap-2 pt-3 border-top">
                    <button
                        type="submit"
                        class="btn btn-outline-program rounded-3 px-4"
                        :disabled="state.isSaving"
                    >
                        <span v-if="state.isSaving" class="spinner-border spinner-border-sm me-1"></span>
                        <i v-else class="bi bi-save me-1"></i>Simpan Jawaban
                    </button>
                    <button
                        type="button"
                        class="btn btn-program rounded-3 px-4"
                        :disabled="state.isSaving"
                        @click="saveReport(true)"
                    >
                        <i class="bi bi-check2-all me-1"></i>Simpan &amp; Lihat Ringkasan
                    </button>
                </div>
            </form>
        </section>

        <!-- Modal Ringkasan Status -->
        <SchoolDetailModal
            :school="showSummaryModal ? currentSchool : null"
            @close="showSummaryModal = false"
        />
    </div>
</template>
