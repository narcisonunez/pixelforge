<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { toRef } from 'vue';
import GenerationCard from '@/components/generations/GenerationCard.vue';
import { Button } from '@/components/ui/button';
import { useLiveGenerations } from '@/composables/useLiveGenerations';
import { create, index } from '@/routes/generations';
import type { Generation, Paginated } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'History', href: index() }],
    },
});

const props = defineProps<{ generations: Paginated<Generation> }>();

const generations = toRef(() => props.generations.data);
useLiveGenerations(generations, 'generations');
</script>

<template>
    <Head title="History" />

    <div class="flex flex-col gap-4 p-4">
        <div class="flex items-center justify-between">
            <h1 class="text-lg font-semibold">
                History
                <span class="font-normal text-muted-foreground">
                    ({{ props.generations.meta.total }})
                </span>
            </h1>
            <Button as-child size="sm">
                <Link :href="create()">New generation</Link>
            </Button>
        </div>

        <div
            v-if="generations.length === 0"
            class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            No generations yet.
        </div>

        <div
            v-else
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
        >
            <GenerationCard
                v-for="generation in generations"
                :key="generation.id"
                :generation="generation"
            />
        </div>

        <nav
            v-if="props.generations.meta.last_page > 1"
            class="flex items-center justify-center gap-2 text-sm"
        >
            <Button
                v-if="props.generations.links.prev"
                variant="outline"
                size="sm"
                as-child
            >
                <Link :href="props.generations.links.prev">Previous</Link>
            </Button>
            <span class="text-muted-foreground">
                Page {{ props.generations.meta.current_page }} of
                {{ props.generations.meta.last_page }}
            </span>
            <Button
                v-if="props.generations.links.next"
                variant="outline"
                size="sm"
                as-child
            >
                <Link :href="props.generations.links.next">Next</Link>
            </Button>
        </nav>
    </div>
</template>
