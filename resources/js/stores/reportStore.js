import { reactive, computed } from 'vue';
import {
    PROGRAMS,
    REPORT_QUESTIONS,
    ANSWER_OPTIONS,
    ANSWER_META,
    STAGE_STATUSES,
} from '../data/mockData';

function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

async function apiRequest(url, options = {}) {
    const headers = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': getCsrfToken(),
        ...(options.headers || {}),
    };

    const response = await fetch(url, {
        ...options,
        headers,
    });

    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
        const firstValidationError = data?.errors
            ? Object.values(data.errors).flat()[0]
            : null;
        throw new Error(firstValidationError || data?.message || 'Terjadi kesalahan pada server.');
    }

    return data;
}

export function calculateSchoolProgress(school) {
    const answers = school.report?.answers || {};
    let totalWeight = 0;
    let completedCount = 0;
    let hasIssue = false;
    let hasProcess = false;

    for (const question of REPORT_QUESTIONS) {
        const answer = answers[question.key] || 'Belum';
        const meta = ANSWER_META[answer] || ANSWER_META.Belum;

        totalWeight += meta.weight;
        if (answer === 'Sudah') {
            completedCount += 1;
        } else if (answer === 'Kendala') {
            hasIssue = true;
        } else if (answer === 'Proses') {
            hasProcess = true;
        }
    }

    const percent = Math.round((totalWeight / REPORT_QUESTIONS.length) * 100);

    let overallStatus = 'belum_mulai';
    if (completedCount === REPORT_QUESTIONS.length) {
        overallStatus = 'selesai';
    } else if (hasIssue) {
        overallStatus = 'kendala';
    } else if (completedCount > 0 || hasProcess) {
        overallStatus = 'proses';
    }

    return {
        percent,
        completedCount,
        hasIssue,
        overallStatus,
    };
}

const state = reactive({
    activeProgram: 'revitalisasi',
    selectedBoId: '',
    selectedSchoolId: '',
    branchOffices: [],
    schools: [],
    programCounts: {
        revitalisasi: 0,
        ifp: 0,
    },
    isLoading: true,
    isLoadingSchools: false,
    isSaving: false,
    loadError: '',
    toast: {
        visible: false,
        title: '',
        message: '',
        variant: 'success',
    },
});

let toastTimer = null;
let schoolsRequestSeq = 0;
const boSchoolsCache = new Map();

function getCacheKey(programId, boId) {
    return `${programId}:${boId}`;
}

export function showToast(title, message, variant = 'success') {
    state.toast.title = title;
    state.toast.message = message;
    state.toast.variant = variant;
    state.toast.visible = true;

    if (toastTimer) {
        clearTimeout(toastTimer);
    }
    toastTimer = setTimeout(() => {
        state.toast.visible = false;
    }, 3800);
}

export function hideToast() {
    state.toast.visible = false;
}

function syncSelectedSchool() {
    const matching = state.schools.filter(
        (s) => s.program === state.activeProgram && s.boId === state.selectedBoId
    );
    if (!matching.some((s) => s.id === state.selectedSchoolId)) {
        state.selectedSchoolId = '';
    }
}

export async function loadReportData(showFeedback = false) {
    state.isLoading = true;
    state.loadError = '';

    if (showFeedback) {
        boSchoolsCache.clear();
    }

    try {
        const params = new URLSearchParams({
            program: state.activeProgram,
            bo_id: state.selectedBoId || '',
        });
        if (showFeedback) {
            params.set('refresh', '1');
        }
        const data = await apiRequest(`/api/report-data?${params.toString()}`, { method: 'GET' });
        state.branchOffices = data.branchOffices || [];
        state.programCounts = {
            revitalisasi: data.programCounts?.revitalisasi ?? 0,
            ifp: data.programCounts?.ifp ?? 0,
        };
        state.selectedBoId = data.selectedBoId || '';
        state.schools = data.schools || [];
        if (state.selectedBoId) {
            boSchoolsCache.set(getCacheKey(state.activeProgram, state.selectedBoId), state.schools);
        }
        syncSelectedSchool();

        if (showFeedback) {
            showToast('Data Diperbarui', 'Data BO dan sekolah berhasil dimuat.', 'info');
        }
    } catch (error) {
        state.loadError = error.message || 'Gagal memuat data.';
        showToast('Gagal Memuat Data', state.loadError, 'warning');
    } finally {
        state.isLoading = false;
    }
}

export async function loadSchoolsForBo(programId = state.activeProgram, boId = state.selectedBoId) {
    const requestSeq = ++schoolsRequestSeq;

    if (boId) {
        const cached = boSchoolsCache.get(getCacheKey(programId, boId));
        if (cached) {
            state.schools = cached;
            state.isLoadingSchools = false;
            syncSelectedSchool();
            return;
        }
    }

    state.isLoadingSchools = true;

    try {
        const params = new URLSearchParams({
            program: programId,
            bo_id: boId || '',
        });
        const data = await apiRequest(`/api/schools?${params.toString()}`, { method: 'GET' });
        if (requestSeq !== schoolsRequestSeq) return;

        const resolvedBoId = data.boId || boId;
        if (resolvedBoId && !boId) {
            state.selectedBoId = resolvedBoId;
        }
        state.schools = data.schools || [];
        if (resolvedBoId) {
            boSchoolsCache.set(getCacheKey(programId, resolvedBoId), state.schools);
        }
        syncSelectedSchool();
    } catch (error) {
        if (requestSeq === schoolsRequestSeq) {
            showToast('Gagal Memuat Sekolah', error.message || 'Gagal memuat daftar sekolah.', 'warning');
        }
    } finally {
        if (requestSeq === schoolsRequestSeq) {
            state.isLoadingSchools = false;
        }
    }
}

export function setBranchOffice(boId) {
    if (boId === state.selectedBoId) return;
    state.selectedBoId = boId || '';
    state.selectedSchoolId = '';
    if (!state.selectedBoId) {
        state.schools = [];
        return;
    }
    loadSchoolsForBo(state.activeProgram, state.selectedBoId);
}

export function setProgram(programId) {
    if (!PROGRAMS[programId] || programId === state.activeProgram) return;
    state.activeProgram = programId;
    state.selectedSchoolId = '';
    if (state.selectedBoId) {
        loadSchoolsForBo(programId, state.selectedBoId);
    } else {
        state.schools = [];
    }
}

export async function updateSchoolReport(schoolId, payload) {
    state.isSaving = true;
    try {
        const data = await apiRequest(`/api/schools/${schoolId}/report`, {
            method: 'PUT',
            body: JSON.stringify({
                answers: payload.answers || {},
            }),
        });

        const index = state.schools.findIndex((s) => s.id === String(schoolId));
        if (index !== -1 && data.school) {
            state.schools[index] = data.school;
        }
        return true;
    } catch (error) {
        showToast('Gagal Menyimpan', error.message, 'warning');
        return false;
    } finally {
        state.isSaving = false;
    }
}

export async function addSchoolTarget({ program, boId, namaSekolah, npsn, kota }) {
    state.isSaving = true;
    try {
        const data = await apiRequest('/api/schools', {
            method: 'POST',
            body: JSON.stringify({
                program,
                bo_id: boId,
                nama_sekolah: namaSekolah,
                npsn,
                kota: kota || null,
            }),
        });

        if (data.school) {
            const targetKey = getCacheKey(program, data.school.boId);
            if (boSchoolsCache.has(targetKey) && boSchoolsCache.get(targetKey) !== state.schools) {
                boSchoolsCache.get(targetKey).unshift(data.school);
            }
            state.schools.unshift(data.school);
            boSchoolsCache.set(targetKey, state.schools);
            state.programCounts[program] = (state.programCounts[program] || 0) + 1;
            state.selectedBoId = data.school.boId;
            state.selectedSchoolId = data.school.id;
            showToast('Sekolah Ditambahkan', `${namaSekolah} berhasil disimpan (${boId}).`);
            return data.school;
        }
        return null;
    } catch (error) {
        showToast('Gagal Menambah Sekolah', error.message, 'warning');
        return null;
    } finally {
        state.isSaving = false;
    }
}

export const useReportStore = () => {
    const activeProgramMeta = computed(() => PROGRAMS[state.activeProgram]);

    const programCounts = computed(() => state.programCounts);

    return {
        state,
        PROGRAMS,
        REPORT_QUESTIONS,
        ANSWER_OPTIONS,
        ANSWER_META,
        STAGE_STATUSES,
        activeProgramMeta,
        programCounts,
        loadReportData,
        loadSchoolsForBo,
        setBranchOffice,
        setProgram,
        updateSchoolReport,
        addSchoolTarget,
        showToast,
        hideToast,
    };
};
