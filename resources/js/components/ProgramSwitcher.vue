<script setup>
import { useReportStore } from '../stores/reportStore';

const { state, PROGRAMS, programCounts, setProgram } = useReportStore();
</script>

<template>
    <div class="program-switcher" role="tablist" aria-label="Pilih Program">
        <button
            type="button"
            role="tab"
            :aria-selected="state.activeProgram === 'revitalisasi'"
            class="program-switch-btn"
            :class="{ 'active-revitalisasi': state.activeProgram === 'revitalisasi' }"
            @click="setProgram('revitalisasi')"
        >
            <i :class="PROGRAMS.revitalisasi.icon"></i>
            <span>Revitalisasi</span>
            <span class="program-count-pill">{{ (programCounts.revitalisasi || 0).toLocaleString('id-ID') }}</span>
        </button>

        <button
            type="button"
            role="tab"
            :aria-selected="state.activeProgram === 'ifp'"
            class="program-switch-btn"
            :class="{ 'active-ifp': state.activeProgram === 'ifp' }"
            @click="setProgram('ifp')"
        >
            <i :class="PROGRAMS.ifp.icon"></i>
            <span>Program IFP</span>
            <span class="program-count-pill">{{ (programCounts.ifp || 0).toLocaleString('id-ID') }}</span>
        </button>
    </div>
</template>
