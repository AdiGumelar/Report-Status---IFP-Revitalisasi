<script setup>
import { onMounted } from 'vue';
import { useReportStore } from './stores/reportStore';
import ProgramSwitcher from './components/ProgramSwitcher.vue';
import BoReportFormView from './components/BoReportFormView.vue';

const { state, loadReportData, hideToast } = useReportStore();

onMounted(() => {
    loadReportData(false);
});
</script>

<template>
    <div class="form-shell" :data-program="state.activeProgram">
        <!-- Clean Centered Header -->
        <header class="app-header py-3 px-3 px-md-4">
            <div class="form-container d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-3">
                    <span class="brand-mark">
                        <i class="bi bi-clipboard2-check-fill"></i>
                    </span>
                    <div>
                        <h6 class="fw-bold mb-0">Form Status Report BO</h6>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
                    <ProgramSwitcher />
                    <button
                        type="button"
                        class="btn btn-sm btn-light border rounded-pill px-3 py-2 text-secondary"
                        title="Muat ulang data terbaru"
                        :disabled="state.isLoading"
                        @click="loadReportData(true)"
                    >
                        <i class="bi bi-arrow-clockwise me-1"></i>Refresh
                    </button>
                </div>
            </div>
        </header>

        <!-- Main Centered Form Area -->
        <main class="flex-grow-1 py-4 px-3 px-md-4">
            <div class="form-container">
                <BoReportFormView />
            </div>
        </main>

        <!-- Bootstrap Toast Notification -->
        <div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1090;">
            <div
                v-if="state.toast.visible"
                class="toast show border-0 shadow-lg rounded-4 overflow-hidden"
                role="alert"
            >
                <div
                    class="toast-header border-0"
                    :class="
                        state.toast.variant === 'warning'
                            ? 'bg-warning text-dark'
                            : state.toast.variant === 'info'
                              ? 'bg-secondary text-white'
                              : 'bg-success text-white'
                    "
                >
                    <i class="bi bi-check-circle-fill me-2"></i>
                    <strong class="me-auto">{{ state.toast.title }}</strong>
                    <button
                        type="button"
                        class="btn-close"
                        :class="{ 'btn-close-white': state.toast.variant !== 'warning' }"
                        @click="hideToast"
                    ></button>
                </div>
                <div class="toast-body bg-white small">
                    {{ state.toast.message }}
                </div>
            </div>
        </div>
    </div>
</template>
