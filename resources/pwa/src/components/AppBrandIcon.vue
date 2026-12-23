<script setup>
defineProps({
    appName: {
        type: String,
        default: 'Sanidad Bucarelia',
    },
    compact: {
        type: Boolean,
        default: false,
    },
    dark: {
        type: Boolean,
        default: false,
    },
});
</script>

<template>
    <span class="inline-flex items-center gap-3">
        <span
            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-accent text-sidebar shadow-soft-sm"
            aria-hidden="true"
        >
            <svg
                class="h-6 w-6"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
                stroke-linejoin="round"
            >
                <path
                    d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z"
                />
            </svg>
        </span>

        <span v-if="!compact" class="min-w-0 text-left">
            <span
                class="block truncate text-xs font-bold uppercase tracking-[0.14em]"
                :class="dark ? 'text-white' : 'text-primary'"
            >
                {{ appName }}
            </span>
            <span
                class="block truncate text-[11px] font-medium"
                :class="dark ? 'text-white/60' : 'text-text/60'"
            >
                App de recolectores
            </span>
        </span>
    </span>
</template>
