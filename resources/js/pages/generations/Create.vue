<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Info, Sparkles } from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { computed, ref, toRef } from 'vue';
import GenerationCard from '@/components/generations/GenerationCard.vue';
import ReferenceImageFields from '@/components/generations/ReferenceImageFields.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useLiveGenerations } from '@/composables/useLiveGenerations';
import { formatUsd } from '@/lib/money';
import { index as credits } from '@/routes/credits';
import {
    create,
    estimate as estimateRoute,
    index,
    store,
} from '@/routes/generations';
import type { Estimate, Generation } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Generate', href: create() }],
    },
});

const props = defineProps<{
    sizes: { value: string; label: string }[];
    qualities: string[];
    limits: { prompt: number; reference_images: number };
    markupPercent: number;
    retry: {
        prompt: string;
        size: string;
        quality: string;
        reference_images: string[];
    } | null;
    recent: { data: Generation[] };
}>();

const page = usePage();

const form = useForm({
    prompt: props.retry?.prompt ?? '',
    size: props.retry?.size ?? '1024x1024',
    quality: props.retry?.quality ?? 'medium',
    reference_images: [...(props.retry?.reference_images ?? [])],
});

const estimate = ref<Estimate | null>(null);
const estimating = ref(false);
const estimateFailed = ref(false);

const filledReferenceImages = computed(() =>
    form.reference_images.filter((url) => url.trim() !== ''),
);

let latestEstimateRequest = 0;

async function refreshEstimate(): Promise<void> {
    const request = ++latestEstimateRequest;
    estimating.value = true;

    try {
        const response = await fetch(
            estimateRoute.url({
                query: {
                    prompt: form.prompt,
                    size: form.size,
                    quality: form.quality,
                    reference_images_count: filledReferenceImages.value.length,
                },
            }),
            { headers: { Accept: 'application/json' } },
        );

        if (!response.ok) {
            throw new Error(`Estimate failed with ${response.status}`);
        }

        const result: Estimate = await response.json();

        if (request === latestEstimateRequest) {
            estimate.value = result;
            estimateFailed.value = false;
        }
    } catch {
        if (request === latestEstimateRequest) {
            estimateFailed.value = true;
        }
    } finally {
        if (request === latestEstimateRequest) {
            estimating.value = false;
        }
    }
}

watchDebounced(
    () => [
        form.prompt,
        form.size,
        form.quality,
        filledReferenceImages.value.length,
        page.props.balance,
    ],
    refreshEstimate,
    { debounce: 250, immediate: true },
);

const promptLength = computed(() => [...form.prompt].length);
const canSubmit = computed(
    () =>
        form.prompt.trim() !== '' &&
        !form.processing &&
        estimate.value?.affordable !== false,
);

const balanceError = computed(
    () => (form.errors as Record<string, string | undefined>).balance,
);

function submit(): void {
    form.transform((data) => ({
        ...data,
        reference_images: data.reference_images.filter(
            (url) => url.trim() !== '',
        ),
    })).post(store.url(), {
        preserveScroll: true,
        onSuccess: () => form.reset('prompt', 'reference_images'),
    });
}

const recent = toRef(() => props.recent.data);
useLiveGenerations(recent, 'recent');

const referenceImageError = computed(
    () =>
        Object.entries(form.errors).find(([key]) =>
            key.startsWith('reference_images'),
        )?.[1],
);
</script>

<template>
    <Head title="Generate" />

    <div class="grid gap-6 p-4 lg:grid-cols-[minmax(0,26rem)_1fr]">
        <form class="flex flex-col gap-6" @submit.prevent="submit">
            <div class="grid gap-2">
                <div class="flex items-baseline justify-between">
                    <Label for="prompt">Prompt</Label>
                    <span
                        class="text-xs tabular-nums"
                        :class="
                            promptLength > limits.prompt
                                ? 'text-red-600'
                                : 'text-muted-foreground'
                        "
                    >
                        {{ promptLength.toLocaleString() }} /
                        {{ limits.prompt.toLocaleString() }}
                    </span>
                </div>
                <textarea
                    id="prompt"
                    v-model="form.prompt"
                    rows="5"
                    required
                    placeholder="A lighthouse on a cliff at dawn, oil painting"
                    class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                    @keydown.meta.enter="submit"
                    @keydown.ctrl.enter="submit"
                />
                <InputError :message="form.errors.prompt" />
            </div>

            <div class="grid gap-2">
                <Label>Size</Label>
                <div class="grid grid-cols-3 gap-2">
                    <button
                        v-for="size in sizes"
                        :key="size.value"
                        type="button"
                        class="flex flex-col items-center gap-2 rounded-lg border p-3 text-xs transition"
                        :class="
                            form.size === size.value
                                ? 'border-foreground bg-accent'
                                : 'border-input hover:bg-accent/50'
                        "
                        @click="form.size = size.value"
                    >
                        <span
                            class="block h-8 rounded-sm border-2 border-current"
                            :style="{
                                aspectRatio: size.value.replace('x', ' / '),
                            }"
                        />
                        <span class="font-medium">{{ size.label }}</span>
                        <span class="text-muted-foreground">{{
                            size.value
                        }}</span>
                    </button>
                </div>
                <InputError :message="form.errors.size" />
            </div>

            <div class="grid gap-2">
                <Label>Quality</Label>
                <div class="grid grid-cols-3 gap-1 rounded-lg bg-muted p-1">
                    <button
                        v-for="quality in qualities"
                        :key="quality"
                        type="button"
                        class="rounded-md py-1.5 text-sm capitalize transition"
                        :class="
                            form.quality === quality
                                ? 'bg-background font-medium shadow-sm'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="form.quality = quality"
                    >
                        {{ quality }}
                    </button>
                </div>
                <InputError :message="form.errors.quality" />
            </div>

            <div class="grid gap-2">
                <Label>
                    Reference images
                    <span class="font-normal text-muted-foreground"
                        >(optional)</span
                    >
                </Label>
                <ReferenceImageFields
                    v-model="form.reference_images"
                    :max="limits.reference_images"
                />
                <p class="text-xs text-muted-foreground">
                    Up to {{ limits.reference_images }}.
                    <template v-if="estimate">
                        Each one is billed as
                        {{ estimate.tokens_per_reference_image }} input tokens.
                    </template>
                </p>
                <InputError :message="referenceImageError" />
            </div>

            <section class="rounded-xl border p-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-medium">Estimated cost</h2>
                    <Spinner v-if="estimating" class="size-4" />
                </div>

                <p
                    v-if="estimate"
                    class="mt-1 text-2xl font-semibold tabular-nums"
                >
                    {{ formatUsd(estimate.min_price, 4) }} –
                    {{ formatUsd(estimate.max_price, 4) }}
                </p>
                <p v-else-if="estimateFailed" class="mt-1 text-sm text-red-600">
                    Couldn't load prices from Pixelforge.
                </p>

                <p class="mt-2 flex gap-1.5 text-xs text-muted-foreground">
                    <Info class="mt-0.5 size-3 shrink-0" />
                    <span>
                        The exact price depends on how many tokens the model
                        uses, which Pixelforge only reports when the image is
                        done. You pay the actual cost plus
                        {{ markupPercent }}%. Failed generations are free.
                    </span>
                </p>

                <div
                    v-if="estimate"
                    class="mt-3 flex items-center justify-between border-t pt-3 text-xs"
                >
                    <span class="text-muted-foreground">
                        Balance {{ formatUsd(estimate.balance, 4) }} · we hold
                        {{ formatUsd(estimate.max_price, 4) }} until it finishes
                    </span>
                    <Link :href="credits()" class="font-medium hover:underline">
                        Buy credits
                    </Link>
                </div>

                <p
                    v-if="estimate && !estimate.affordable"
                    class="mt-3 rounded-md bg-amber-50 p-2 text-xs text-amber-900 dark:bg-amber-950 dark:text-amber-200"
                >
                    Not enough credits for the most this generation could cost.
                    <Link :href="credits()" class="font-medium underline">
                        Add credits
                    </Link>
                    to continue.
                </p>
                <InputError class="mt-2" :message="balanceError" />
            </section>

            <Button type="submit" size="lg" :disabled="!canSubmit">
                <Spinner v-if="form.processing" />
                <Sparkles v-else />
                Generate
            </Button>
        </form>

        <section class="flex flex-col gap-4">
            <div class="flex items-center justify-between">
                <h2 class="font-medium">Recent generations</h2>
                <Link
                    :href="index()"
                    class="text-sm text-muted-foreground hover:underline"
                >
                    View all
                </Link>
            </div>

            <div
                v-if="recent.length === 0"
                class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
            >
                Your images will show up here.
            </div>

            <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <GenerationCard
                    v-for="generation in recent"
                    :key="generation.id"
                    :generation="generation"
                />
            </div>
        </section>
    </div>
</template>
