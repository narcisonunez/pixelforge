<script setup lang="ts">
import {
    CircleAlert,
    CircleCheck,
    Clock,
    LoaderCircle,
    Send,
} from '@lucide/vue';
import { computed } from 'vue';
import type { Generation } from '@/types';

const props = defineProps<{ generation: Generation }>();

const appearance = computed(() => {
    switch (props.generation.status) {
        case 'pending':
            return {
                label:
                    props.generation.submit_attempts > 1
                        ? 'Waiting for capacity'
                        : 'Submitting',
                icon: Send,
                class: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
            };
        case 'queued':
            return {
                label: 'Queued',
                icon: Clock,
                class: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
            };
        case 'processing':
            return {
                label: 'Processing',
                icon: LoaderCircle,
                class: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300',
            };
        case 'succeeded':
            return {
                label: 'Succeeded',
                icon: CircleCheck,
                class: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
            };
        default:
            return {
                label: 'Failed',
                icon: CircleAlert,
                class: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
            };
    }
});
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium"
        :class="appearance.class"
    >
        <component
            :is="appearance.icon"
            class="size-3"
            :class="{ 'animate-spin': generation.status === 'processing' }"
        />
        {{ appearance.label }}
    </span>
</template>
