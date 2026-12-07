<script setup>
import { computed } from 'vue';
import { useReportStore, calculateSchoolProgress } from '../stores/reportStore';

const props = defineProps({
    school: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['close', 'select-stage']);

const { state, MILESTONES, STAGE_STATUSES, PROGRAMS } = useReportStore();

const progress = computed(() => (props.school ? calculateSchoolProgress(props.school) : null));
const boInfo = computed(() =>
    props.school ? state.branchOffices.find((b) => b.id === props.school.boId) : null
);
const programInfo = computed(() => (props.school ? PROGRAMS[props.school.program] : null));

function getMarkerClass(status) {
    if (status === 'selesai') return 'bg-success text-white';
    if (status === 'proses') return 'bg-primary text-white';
    if (status === 'kendala') return 'bg-danger text-white';
    return 'bg-light text-secondary border';
}
</script>

<template>
    <div
        v-if="school"
        class="modal fade show d-block"
        tabindex="-1"
        style="background: rgba(15, 23, 42, 0.55);"
        @click.self="emit('close')"
    >
        <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                <div class="modal-header border-bottom bg-light px-4 py-3">
                    <div>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <span class="badge bg-program-soft rounded-pill px-2 py-1">
                                {{ programInfo?.name }}
                            </span>
                            <span class="badge text-bg-light border rounded-pill">
                                {{ boInfo ? `${boInfo.id} - ${boInfo.name}` : school.boId }}
                            </span>
                            <span class="text-muted small">NPSN: {{ school.npsn }}</span>
                        </div>
                        <h5 class="modal-title fw-bold mb-0">{{ school.namaSekolah }}</h5>
                    </div>
                    <button type="button" class="btn-close" aria-label="Tutup" @click="emit('close')"></button>
                </div>

                <div class="modal-body p-4">
                    <div class="p-3 rounded-3 bg-light border mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small fw-semibold text-secondary">
                                Ringkasan Progres ({{ progress.completedCount }}/{{ MILESTONES.length }} Tahap Selesai)
                            </span>
                            <span class="fw-bold text-program">{{ progress.percent }}%</span>
                        </div>
                        <div class="progress rounded-pill" style="height: 9px;">
                            <div
                                class="progress-bar progress-bar-program rounded-pill"
                                role="progressbar"
                                :style="{ width: progress.percent + '%' }"
                            ></div>
                        </div>
                    </div>

                    <div class="mt-2">
                        <div v-for="m in MILESTONES" :key="m.key" class="timeline-item">
                            <div
                                class="timeline-marker"
                                :class="getMarkerClass(school.stages?.[m.key]?.status)"
                            >
                                <i
                                    v-if="school.stages?.[m.key]?.status === 'selesai'"
                                    class="bi bi-check-lg"
                                ></i>
                                <i
                                    v-else-if="school.stages?.[m.key]?.status === 'kendala'"
                                    class="bi bi-exclamation-lg"
                                ></i>
                                <span v-else>{{ m.step }}</span>
                            </div>

                            <div class="card border rounded-3 shadow-none">
                                <div class="card-body p-3">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                        <div>
                                            <div class="fw-semibold small">{{ m.step }}. {{ m.title }}</div>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span
                                                class="status-pill"
                                                :class="'status-pill-' + (school.stages?.[m.key]?.status || 'belum_mulai')"
                                            >
                                                <i :class="STAGE_STATUSES[school.stages?.[m.key]?.status || 'belum_mulai'].icon"></i>
                                                {{ STAGE_STATUSES[school.stages?.[m.key]?.status || 'belum_mulai'].label }}
                                            </span>
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-program rounded-3"
                                                @click="emit('select-stage', m.key)"
                                            >
                                                Isi
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Sub-Tahapan Badges -->
                                    <div v-if="m.subSteps?.length" class="d-flex flex-wrap gap-1 mt-2 pt-2 border-top">
                                        <span
                                            v-for="sub in m.subSteps"
                                            :key="sub.key"
                                            class="status-pill py-0 px-2"
                                            style="font-size: 0.7rem;"
                                            :class="'status-pill-' + (school.stages?.[m.key]?.subSteps?.[sub.key] || 'belum_mulai')"
                                        >
                                            <i :class="STAGE_STATUSES[school.stages?.[m.key]?.subSteps?.[sub.key] || 'belum_mulai'].icon"></i>
                                            {{ sub.label }}
                                        </span>
                                    </div>

                                    <div
                                        v-if="school.stages?.[m.key]?.tanggalMulai || school.stages?.[m.key]?.tanggalSelesai"
                                        class="mt-2 pt-2 border-top small text-secondary"
                                    >
                                        <i class="bi bi-calendar3 me-1 text-muted"></i>
                                        <span>
                                            Mulai: <strong class="text-dark">{{ school.stages?.[m.key]?.tanggalMulai || '-' }}</strong>
                                            <span class="mx-2">•</span>
                                            Selesai: <strong class="text-dark">{{ school.stages?.[m.key]?.tanggalSelesai || '-' }}</strong>
                                        </span>
                                    </div>

                                    <p
                                        v-if="school.stages?.[m.key]?.catatan"
                                        class="mb-0 mt-2 small bg-light rounded-2 p-2 text-secondary"
                                    >
                                        {{ school.stages?.[m.key]?.catatan }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light px-4 py-3">
                    <button type="button" class="btn btn-light border rounded-3" @click="emit('close')">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
