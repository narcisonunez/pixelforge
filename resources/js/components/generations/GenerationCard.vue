<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ImageOff, RotateCcw, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import StatusBadge from '@/components/generations/StatusBadge.vue';
import { formatUsd } from '@/lib/money';
import { create } from '@/routes/generations';
import type { Generation } from '@/types';
import { isActive } from '@/types';

const props = defineProps<{ generation: Generation }>();

const aspect = computed(() => {
    const [width, height] = props.generation.size.split('x');

    return `${width} / ${height}`;
});

const estimate = computed(
    () =>
        `${formatUsd(props.generation.estimated_min_price, 4)} – ${formatUsd(props.generation.estimated_max_price, 4)}`,
);

const createdAt = computed(() =>
    new Date(props.generation.created_at).toLocaleString(),
);

const activity = computed(() => {
    switch (props.generation.status) {
        case 'pending':
            return props.generation.submit_attempts > 1
                ? 'Pixelforge is busy, retrying automatically…'
                : 'Sending to Pixelforge…';
        case 'queued':
            return 'Waiting in Pixelforge’s queue…';
        default:
            return 'Generating your image…';
    }
});
</script>

<template>
    <article
        class="flex flex-col overflow-hidden rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border"
    >
        <div
            class="relative flex items-center justify-center bg-muted"
            :style="{ aspectRatio: aspect }"
        >
            <a
                v-if="generation.image_url"
                :href="generation.image_url"
                target="_blank"
                rel="noopener"
                class="absolute inset-0"
            >
                <img
                    :src="generation.image_url"
                    :alt="generation.prompt"
                    class="size-full object-cover"
                    loading="lazy"
                />
            </a>
            <div
                v-else-if="isActive(generation)"
                class="flex flex-col items-center gap-3 px-4 text-center text-sm text-muted-foreground"
            >
                <div
                    class="size-8 animate-spin rounded-full border-2 border-muted-foreground/30 border-t-muted-foreground"
                />
                {{ activity }}
            </div>
            <div
                v-else-if="generation.status === 'failed'"
                class="flex flex-col items-center gap-2 px-6 text-center text-sm text-red-700 dark:text-red-400"
            >
                <TriangleAlert class="size-6" />
                {{ generation.error_message }}
            </div>
            <div
                v-else-if="generation.image_expired"
                class="flex flex-col items-center gap-2 px-6 text-center text-sm text-muted-foreground"
            >
                <ImageOff class="size-6" />
                Image link expired. Pixelforge keeps images for 24 hours.
            </div>
        </div>

        <div class="flex flex-1 flex-col gap-3 p-4">
            <div class="flex items-center justify-between gap-2">
                <StatusBadge :generation="generation" />
                <span class="text-xs text-muted-foreground">
                    {{ generation.size }} · {{ generation.quality }}
                </span>
            </div>

            <p class="line-clamp-3 text-sm" :title="generation.prompt">
                {{ generation.prompt }}
            </p>

            <dl class="mt-auto grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                <dt class="text-muted-foreground">Estimate</dt>
                <dd class="text-right tabular-nums">{{ estimate }}</dd>

                <dt class="text-muted-foreground">Charged</dt>
                <dd class="text-right font-medium tabular-nums">
                    <template v-if="generation.status === 'succeeded'">
                        {{ formatUsd(generation.price!) }}
                    </template>
                    <template v-else-if="generation.status === 'failed'">
                        Free (failed)
                    </template>
                    <template v-else>
                        <span class="text-muted-foreground">When finished</span>
                    </template>
                </dd>
            </dl>

            <details v-if="generation.tokens" class="text-xs">
                <summary class="cursor-pointer text-muted-foreground">
                    Token usage
                </summary>
                <dl class="mt-2 grid grid-cols-2 gap-y-1 tabular-nums">
                    <dt class="text-muted-foreground">Prompt text</dt>
                    <dd class="text-right">
                        {{ generation.tokens.input_text.toLocaleString() }}
                    </dd>
                    <dt class="text-muted-foreground">Reference images</dt>
                    <dd class="text-right">
                        {{ generation.tokens.input_image.toLocaleString() }}
                    </dd>
                    <dt class="text-muted-foreground">Output</dt>
                    <dd class="text-right">
                        {{ generation.tokens.output.toLocaleString() }}
                    </dd>
                    <dt class="text-muted-foreground">Reasoning</dt>
                    <dd class="text-right">
                        {{ generation.tokens.reasoning.toLocaleString() }}
                    </dd>
                </dl>
            </details>

            <div
                class="flex items-center justify-between text-xs text-muted-foreground"
            >
                <time :datetime="generation.created_at">{{ createdAt }}</time>
                <Link
                    v-if="generation.status === 'failed'"
                    :href="create({ query: { from: generation.id } })"
                    class="inline-flex items-center gap-1 font-medium text-foreground hover:underline"
                >
                    <RotateCcw class="size-3" />
                    {{ generation.retryable ? 'Try again' : 'Edit & retry' }}
                </Link>
            </div>
        </div>
    </article>
</template>
