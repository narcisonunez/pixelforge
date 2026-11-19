<script setup lang="ts">
import { ImagePlus, X } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

defineProps<{ max: number }>();

const examplePlaceholder = 'https://example.com/style.png';

const urls = defineModel<string[]>({ required: true });

function update(position: number, value: string | number): void {
    urls.value = urls.value.map((url, i) =>
        i === position ? String(value) : url,
    );
}

function remove(position: number): void {
    urls.value = urls.value.filter((_, i) => i !== position);
}
</script>

<template>
    <div class="grid gap-2">
        <div v-for="(url, position) in urls" :key="position" class="flex gap-2">
            <Input
                :model-value="url"
                type="url"
                :placeholder="examplePlaceholder"
                @update:model-value="update(position, $event)"
            />
            <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label="Remove reference image"
                @click="remove(position)"
            >
                <X />
            </Button>
        </div>
        <Button
            v-if="urls.length < max"
            type="button"
            variant="outline"
            size="sm"
            class="justify-self-start"
            @click="urls = [...urls, '']"
        >
            <ImagePlus />
            Add reference image
        </Button>
    </div>
</template>
