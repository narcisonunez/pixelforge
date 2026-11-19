<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { formatUsd } from '@/lib/money';
import { index, store } from '@/routes/credits';
import { create } from '@/routes/generations';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Credits', href: index() }],
    },
});

type Transaction = {
    id: number;
    type: 'purchase' | 'hold' | 'hold_release' | 'charge';
    label: string;
    amount: string;
    balance_after: string;
    generation: { uuid: string; prompt: string } | null;
    created_at: string;
};

const props = defineProps<{
    packs: number[];
    transactions: {
        data: Transaction[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();

const page = usePage();
const balance = computed(() => page.props.balance ?? '0');
const buying = ref<number | null>(null);

function buy(dollars: number): void {
    buying.value = dollars;
    router.post(
        store.url(),
        { dollars },
        { preserveScroll: true, onFinish: () => (buying.value = null) },
    );
}
</script>

<template>
    <Head title="Credits" />

    <div class="flex max-w-4xl flex-col gap-6 p-4">
        <section
            class="flex flex-col gap-4 rounded-xl border p-6 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <p
                    class="flex items-center gap-2 text-sm text-muted-foreground"
                >
                    <Wallet class="size-4" /> Available balance
                </p>
                <p class="mt-1 text-3xl font-semibold tabular-nums">
                    {{ formatUsd(balance) }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    1 credit = $1. While a generation runs we hold the most it
                    could cost, then charge the exact price.
                </p>
            </div>
            <div class="flex gap-2">
                <Button
                    v-for="dollars in packs"
                    :key="dollars"
                    variant="outline"
                    :disabled="buying !== null"
                    @click="buy(dollars)"
                >
                    Buy ${{ dollars }}
                </Button>
            </div>
        </section>

        <section class="overflow-hidden rounded-xl border">
            <h2 class="border-b px-4 py-3 text-sm font-medium">Activity</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-muted-foreground">
                        <tr class="border-b">
                            <th class="px-4 py-2 font-medium">Date</th>
                            <th class="px-4 py-2 font-medium">Description</th>
                            <th class="px-4 py-2 text-right font-medium">
                                Amount
                            </th>
                            <th class="px-4 py-2 text-right font-medium">
                                Balance
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="transaction in props.transactions.data"
                            :key="transaction.id"
                            class="border-b last:border-0"
                        >
                            <td
                                class="px-4 py-2 whitespace-nowrap text-muted-foreground"
                            >
                                {{
                                    new Date(
                                        transaction.created_at,
                                    ).toLocaleString()
                                }}
                            </td>
                            <td class="px-4 py-2">
                                {{ transaction.label }}
                                <span
                                    v-if="transaction.generation"
                                    class="block max-w-xs truncate text-xs text-muted-foreground"
                                >
                                    “{{ transaction.generation.prompt }}”
                                </span>
                            </td>
                            <td
                                class="px-4 py-2 text-right whitespace-nowrap tabular-nums"
                                :class="
                                    transaction.amount.startsWith('-')
                                        ? ''
                                        : 'text-emerald-700 dark:text-emerald-400'
                                "
                            >
                                {{ formatUsd(transaction.amount) }}
                            </td>
                            <td
                                class="px-4 py-2 text-right whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                {{ formatUsd(transaction.balance_after) }}
                            </td>
                        </tr>
                        <tr v-if="props.transactions.data.length === 0">
                            <td
                                colspan="4"
                                class="px-4 py-8 text-center text-muted-foreground"
                            >
                                No activity yet. Buy credits, then
                                <Link :href="create()" class="underline"
                                    >generate an image</Link
                                >.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="
                    props.transactions.prev_page_url ||
                    props.transactions.next_page_url
                "
                class="flex justify-between border-t px-4 py-2 text-sm"
            >
                <Link
                    v-if="props.transactions.prev_page_url"
                    :href="props.transactions.prev_page_url"
                    preserve-scroll
                >
                    ← Newer
                </Link>
                <span v-else />
                <Link
                    v-if="props.transactions.next_page_url"
                    :href="props.transactions.next_page_url"
                    preserve-scroll
                >
                    Older →
                </Link>
            </div>
        </section>
    </div>
</template>
