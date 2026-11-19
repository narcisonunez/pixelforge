import { usePoll } from '@inertiajs/vue3';
import type { Ref } from 'vue';
import { computed, watch } from 'vue';
import type { Generation } from '@/types';
import { isActive } from '@/types';

export function useLiveGenerations(
    generations: Ref<Generation[]>,
    propName: string,
): void {
    const { start, stop } = usePoll(
        2000,
        { only: [propName, 'balance'] },
        { autoStart: false },
    );

    const hasActive = computed(() => generations.value.some(isActive));

    watch(hasActive, (active) => (active ? start() : stop()), {
        immediate: true,
    });
}
