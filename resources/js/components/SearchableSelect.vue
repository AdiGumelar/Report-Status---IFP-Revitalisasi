<script setup>
import { ref, computed, watch, nextTick, onMounted, onBeforeUnmount } from 'vue';

const props = defineProps({
    modelValue: {
        type: String,
        default: '',
    },
    options: {
        type: Array,
        default: () => [],
    },
    placeholder: {
        type: String,
        default: 'Pilih opsi...',
    },
    searchPlaceholder: {
        type: String,
        default: 'Ketik untuk mencari...',
    },
    emptyText: {
        type: String,
        default: 'Data tidak ditemukan',
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['update:modelValue']);

const rootRef = ref(null);
const searchInputRef = ref(null);
const isOpen = ref(false);
const query = ref('');

const selectedOption = computed(() =>
    props.options.find((opt) => opt.value === props.modelValue) || null
);

const MAX_VISIBLE_OPTIONS = 150;

const filteredOptions = computed(() => {
    const q = query.value.trim().toLowerCase();
    if (!q) return props.options;
    return props.options.filter((opt) => {
        const haystack = `${opt.label} ${opt.sublabel || ''} ${opt.searchText || ''}`.toLowerCase();
        return haystack.includes(q);
    });
});

const visibleOptions = computed(() => filteredOptions.value.slice(0, MAX_VISIBLE_OPTIONS));

async function openDropdown() {
    if (props.disabled) return;
    isOpen.value = !isOpen.value;
    if (isOpen.value) {
        query.value = '';
        await nextTick();
        searchInputRef.value?.focus();
    }
}

function closeDropdown() {
    isOpen.value = false;
    query.value = '';
}

function selectOption(option) {
    emit('update:modelValue', option.value);
    closeDropdown();
}

function handleDocumentClick(event) {
    if (isOpen.value && rootRef.value && !rootRef.value.contains(event.target)) {
        closeDropdown();
    }
}

function handleKeydown(event) {
    if (event.key === 'Escape' && isOpen.value) {
        closeDropdown();
    }
}

watch(
    () => props.disabled,
    (isDisabled) => {
        if (isDisabled) closeDropdown();
    }
);

onMounted(() => {
    document.addEventListener('click', handleDocumentClick);
    document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleDocumentClick);
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div ref="rootRef" class="searchable-select position-relative">
        <button
            type="button"
            class="form-select searchable-select-trigger text-start rounded-3 d-flex align-items-center justify-content-between"
            :class="{ 'is-open': isOpen, 'bg-light text-muted': disabled }"
            :disabled="disabled"
            :aria-expanded="isOpen"
            @click="openDropdown"
        >
            <span class="text-truncate pe-2">
                <template v-if="selectedOption">
                    <span class="fw-medium text-dark">{{ selectedOption.label }}</span>
                    <span v-if="selectedOption.sublabel" class="text-muted small ms-1">
                        — {{ selectedOption.sublabel }}
                    </span>
                </template>
                <span v-else class="text-muted">{{ placeholder }}</span>
            </span>
        </button>

        <div v-if="isOpen" class="searchable-select-menu shadow-lg rounded-4 p-2">
            <div class="input-group input-group-sm mb-2">
                <span class="input-group-text bg-light border-end-0 rounded-start-3">
                    <i class="bi bi-search text-muted"></i>
                </span>
                <input
                    ref="searchInputRef"
                    v-model="query"
                    type="text"
                    class="form-control border-start-0 rounded-end-3"
                    :placeholder="searchPlaceholder"
                />
                <button
                    v-if="query"
                    type="button"
                    class="btn btn-light border rounded-end-3"
                    aria-label="Hapus pencarian"
                    @click="query = ''; searchInputRef?.focus()"
                >
                    <i class="bi bi-x"></i>
                </button>
            </div>

            <div class="searchable-select-list">
                <div v-if="filteredOptions.length === 0" class="text-center text-muted small py-3">
                    {{ emptyText }}
                </div>
                <button
                    v-for="opt in visibleOptions"
                    :key="opt.value"
                    type="button"
                    class="searchable-select-item"
                    :class="{ 'is-active': opt.value === modelValue }"
                    @click="selectOption(opt)"
                >
                    <div class="min-w-0">
                        <div class="small fw-semibold text-truncate">{{ opt.label }}</div>
                        <div v-if="opt.sublabel" class="text-muted text-truncate" style="font-size: 0.74rem;">
                            {{ opt.sublabel }}
                        </div>
                    </div>
                    <i v-if="opt.value === modelValue" class="bi bi-check-lg text-program flex-shrink-0"></i>
                </button>
                <div
                    v-if="filteredOptions.length > visibleOptions.length"
                    class="text-center text-muted py-2 px-2 border-top"
                    style="font-size: 0.72rem;"
                >
                    Menampilkan {{ visibleOptions.length }} dari {{ filteredOptions.length.toLocaleString('id-ID') }} data. Ketik untuk menyaring.
                </div>
            </div>
        </div>
    </div>
</template>
