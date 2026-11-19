<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CircleCheck, CircleX } from '@lucide/vue';
import { reactive } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatUsd } from '@/lib/money';
import { report } from '@/routes/admin';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Admin report', href: report() }],
    },
});

type Amounts = {
    generations: number;
    charged: string;
    cost: string;
    profit: string;
};

type DayRow = Amounts & {
    date: string;
    pixelforge_cost: string | null;
    reconciled: boolean | null;
};

type UserRow = Amounts & {
    user: { user_id: number; name: string; email?: string };
};

type DayUserRow = UserRow & { date: string };

const props = defineProps<{
    range: { start: string; end: string };
    report: {
        days: DayRow[];
        users: UserRow[];
        day_users: DayUserRow[];
        totals: Amounts;
        pixelforge_available: boolean;
    };
}>();

const filters = reactive({ ...props.range });

function apply(): void {
    router.get(report.url(), filters, { preserveState: true });
}
</script>

<template>
    <Head title="Admin report" />

    <div class="flex flex-col gap-6 p-4">
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="apply">
            <div class="grid gap-1">
                <Label for="start">From (UTC)</Label>
                <Input id="start" v-model="filters.start" type="date" />
            </div>
            <div class="grid gap-1">
                <Label for="end">To (UTC)</Label>
                <Input id="end" v-model="filters.end" type="date" />
            </div>
            <Button type="submit">Apply</Button>
            <p class="text-xs text-muted-foreground">
                Days follow Pixelforge's billing: the UTC day a generation
                completed. Up to 92 days.
            </p>
        </form>

        <div class="grid gap-4 sm:grid-cols-4">
            <div class="rounded-xl border p-4">
                <p class="text-xs text-muted-foreground">Generations billed</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ props.report.totals.generations }}
                </p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-xs text-muted-foreground">Credit spend</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ formatUsd(props.report.totals.charged) }}
                </p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-xs text-muted-foreground">Provider cost</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ formatUsd(props.report.totals.cost) }}
                </p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-xs text-muted-foreground">Profit</p>
                <p
                    class="mt-1 text-2xl font-semibold text-emerald-700 tabular-nums dark:text-emerald-400"
                >
                    {{ formatUsd(props.report.totals.profit) }}
                </p>
            </div>
        </div>

        <section class="overflow-hidden rounded-xl border">
            <h2 class="border-b px-4 py-3 text-sm font-medium">
                By day
                <span
                    v-if="!props.report.pixelforge_available"
                    class="ml-2 font-normal text-amber-700"
                >
                    Pixelforge usage is unavailable right now.
                </span>
            </h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm tabular-nums">
                    <thead class="text-left text-xs text-muted-foreground">
                        <tr class="border-b">
                            <th class="px-4 py-2 font-medium">Date</th>
                            <th class="px-4 py-2 text-right font-medium">
                                Generations
                            </th>
                            <th class="px-4 py-2 text-right font-medium">
                                Credit spend
                            </th>
                            <th class="px-4 py-2 text-right font-medium">
                                Provider cost
                            </th>
                            <th class="px-4 py-2 text-right font-medium">
                                Pixelforge reports
                            </th>
                            <th class="px-4 py-2 text-right font-medium">
                                Profit
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="day in props.report.days"
                            :key="day.date"
                            class="border-b last:border-0"
                            :class="{
                                'text-muted-foreground':
                                    day.generations === 0 &&
                                    day.pixelforge_cost === '0.000000000',
                            }"
                        >
                            <td class="px-4 py-2">{{ day.date }}</td>
                            <td class="px-4 py-2 text-right">
                                {{ day.generations }}
                            </td>
                            <td class="px-4 py-2 text-right">
                                {{ formatUsd(day.charged) }}
                            </td>
                            <td class="px-4 py-2 text-right">
                                {{ formatUsd(day.cost) }}
                            </td>
                            <td class="px-4 py-2 text-right">
                                <span
                                    v-if="day.pixelforge_cost !== null"
                                    class="inline-flex items-center gap-1"
                                    :class="
                                        day.reconciled
                                            ? ''
                                            : 'font-medium text-red-600'
                                    "
                                >
                                    {{ formatUsd(day.pixelforge_cost) }}
                                    <CircleCheck
                                        v-if="day.reconciled"
                                        class="size-3.5 text-emerald-600"
                                    />
                                    <CircleX v-else class="size-3.5" />
                                </span>
                                <span v-else>—</span>
                            </td>
                            <td class="px-4 py-2 text-right">
                                {{ formatUsd(day.profit) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="overflow-hidden rounded-xl border">
            <h2 class="border-b px-4 py-3 text-sm font-medium">By user</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm tabular-nums">
                    <thead class="text-left text-xs text-muted-foreground">
                        <tr class="border-b">
                            <th class="px-4 py-2 font-medium">User</th>
                            <th class="px-4 py-2 text-right font-medium">
                                Generations
                            </th>
                            <th class="px-4 py-2 text-right font-medium">
                                Credit spend
                            </th>
                            <th class="px-4 py-2 text-right font-medium">
                                Provider cost
                            </th>
                            <th class="px-4 py-2 text-right font-medium">
                                Profit
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in props.report.users"
                            :key="row.user.user_id"
                            class="border-b last:border-0"
                        >
                            <td class="px-4 py-2">
                                {{ row.user.name }}
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ row.user.email }}</span
                                >
                            </td>
                            <td class="px-4 py-2 text-right">
                                {{ row.generations }}
                            </td>
                            <td class="px-4 py-2 text-right">
                                {{ formatUsd(row.charged) }}
                            </td>
                            <td class="px-4 py-2 text-right">
                                {{ formatUsd(row.cost) }}
                            </td>
                            <td class="px-4 py-2 text-right">
                                {{ formatUsd(row.profit) }}
                            </td>
                        </tr>
                        <tr v-if="props.report.users.length === 0">
                            <td
                                colspan="5"
                                class="px-4 py-6 text-center text-muted-foreground"
                            >
                                No billed generations in this range.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="overflow-hidden rounded-xl border">
            <h2 class="border-b px-4 py-3 text-sm font-medium">
                By day and user
            </h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm tabular-nums">
                    <thead class="text-left text-xs text-muted-foreground">
                        <tr class="border-b">
                            <th class="px-4 py-2 font-medium">Date</th>
                            <th class="px-4 py-2 font-medium">User</th>
                            <th class="px-4 py-2 text-right font-medium">
                                Generations
                            </th>
                            <th class="px-4 py-2 text-right font-medium">
                                Credit spend
                            </th>
                            <th class="px-4 py-2 text-right font-medium">
                                Provider cost
                            </th>
                            <th class="px-4 py-2 text-right font-medium">
                                Profit
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in props.report.day_users"
                            :key="`${row.date}-${row.user.user_id}`"
                            class="border-b last:border-0"
                        >
                            <td class="px-4 py-2">{{ row.date }}</td>
                            <td class="px-4 py-2">{{ row.user.name }}</td>
                            <td class="px-4 py-2 text-right">
                                {{ row.generations }}
                            </td>
                            <td class="px-4 py-2 text-right">
                                {{ formatUsd(row.charged) }}
                            </td>
                            <td class="px-4 py-2 text-right">
                                {{ formatUsd(row.cost) }}
                            </td>
                            <td class="px-4 py-2 text-right">
                                {{ formatUsd(row.profit) }}
                            </td>
                        </tr>
                        <tr v-if="props.report.day_users.length === 0">
                            <td
                                colspan="6"
                                class="px-4 py-6 text-center text-muted-foreground"
                            >
                                No billed generations in this range.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
