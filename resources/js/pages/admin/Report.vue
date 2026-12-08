<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';
import { report as reportRoute } from '@/routes/admin';
import type { AdminReport } from '@/types/credits';

const props = defineProps<{
    report: AdminReport;
    maxDays: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Admin report', href: reportRoute() }],
    },
});

const from = ref(props.report.from);
const to = ref(props.report.to);
const loading = ref(false);

function apply() {
    router.get(
        reportRoute.url({ query: { from: from.value, to: to.value } }),
        {},
        {
            preserveScroll: true,
            onStart: () => (loading.value = true),
            onFinish: () => (loading.value = false),
        },
    );
}

const money = (nano: number) => formatMoney(nano, props.report.currency);

const margin = computed(() => {
    const { charged, profit } = props.report.totals;

    return charged > 0 ? `${((profit / charged) * 100).toFixed(1)}%` : '—';
});

// Newest first reads better; empty days are kept so gaps are visible.
const daily = computed(() => [...props.report.daily].reverse());

const providerLabel = (p: string) => (p === 'pixel-forge' ? 'Pixelforge' : p);
</script>

<template>
    <Head title="Admin report" />

    <div class="mx-auto w-full max-w-6xl space-y-8 p-4 md:p-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <Heading
                class="!mb-0"
                title="Spend report"
                :description="`Succeeded generations by UTC completion day, ${report.from} to ${report.to}.`"
            />
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="apply"
            >
                <div class="grid gap-1">
                    <Label for="from" class="text-xs">From</Label>
                    <Input id="from" v-model="from" type="date" :max="to" />
                </div>
                <div class="grid gap-1">
                    <Label for="to" class="text-xs">To</Label>
                    <Input id="to" v-model="to" type="date" :min="from" />
                </div>
                <Button type="submit" :disabled="loading">Apply</Button>
            </form>
        </div>
        <p class="-mt-5 text-xs text-muted-foreground">
            Up to {{ maxDays }} days. Amounts in {{ report.currency }}.
        </p>

        <!-- Totals -->
        <section
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5"
            aria-label="Totals"
        >
            <div class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Charged to users</p>
                <p
                    class="mt-1 text-xl font-semibold tabular-nums"
                    data-test="charged"
                >
                    {{ money(report.totals.charged) }}
                </p>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Provider costs</p>
                <p class="mt-1 text-xl font-semibold tabular-nums">
                    {{ money(report.totals.provider_cost) }}
                </p>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Profit</p>
                <p class="mt-1 text-xl font-semibold tabular-nums">
                    {{ money(report.totals.profit) }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ margin }} of charges
                </p>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Generations</p>
                <p class="mt-1 text-xl font-semibold tabular-nums">
                    {{ report.totals.generations.toLocaleString() }}
                </p>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Credits bought</p>
                <p class="mt-1 text-xl font-semibold tabular-nums">
                    {{ money(report.totals.purchased) }}
                </p>
            </div>
        </section>

        <!-- Reconciliation -->
        <section
            v-for="r in report.reconciliation"
            :key="r.provider"
            :aria-labelledby="`rec-${r.provider}`"
        >
            <h2 :id="`rec-${r.provider}`" class="mb-1 font-medium">
                {{ providerLabel(r.provider) }} reconciliation
            </h2>
            <p class="mb-3 text-sm text-muted-foreground">
                Our recorded provider cost against what
                {{ providerLabel(r.provider) }} reports for its API key.
            </p>

            <div
                v-if="!r.available"
                class="flex gap-2 rounded-xl border border-destructive/40 bg-destructive/5 p-4 text-sm"
                role="alert"
            >
                <CircleAlert class="mt-0.5 size-4 shrink-0 text-destructive" />
                {{ r.error }}
            </div>

            <template v-else-if="r.totals">
                <div
                    :class="
                        cn(
                            'mb-3 flex items-center gap-2 rounded-xl border p-4 text-sm',
                            r.totals.difference === 0
                                ? 'border-emerald-600/30 bg-emerald-600/5'
                                : 'border-amber-600/40 bg-amber-500/5',
                        )
                    "
                    data-test="reconciliation"
                >
                    <CircleCheck
                        v-if="r.totals.difference === 0"
                        class="size-4 shrink-0 text-emerald-700 dark:text-emerald-400"
                    />
                    <CircleAlert
                        v-else
                        class="size-4 shrink-0 text-amber-700 dark:text-amber-400"
                    />
                    <span v-if="r.totals.difference === 0">
                        Matches: {{ money(r.totals.reported_cost) }} reported,
                        {{ money(r.totals.recorded_cost) }} recorded.
                    </span>
                    <span v-else>
                        Off by {{ money(r.totals.difference) }}:
                        {{ money(r.totals.reported_cost) }} reported,
                        {{ money(r.totals.recorded_cost) }} recorded. Usually an
                        image still waiting for its webhook, or other traffic on
                        the same API key.
                    </span>
                </div>

                <div class="overflow-x-auto rounded-xl border">
                    <table class="w-full text-sm">
                        <thead
                            class="bg-muted/50 text-left text-muted-foreground"
                        >
                            <tr>
                                <th class="px-4 py-2 font-medium">Day</th>
                                <th class="px-4 py-2 text-right font-medium">
                                    Recorded
                                </th>
                                <th class="px-4 py-2 text-right font-medium">
                                    Reported
                                </th>
                                <th class="px-4 py-2 text-right font-medium">
                                    Difference
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="d in [...r.days]
                                    .reverse()
                                    .filter(
                                        (d) =>
                                            d.recorded_cost ||
                                            d.reported_cost ||
                                            d.recorded_generations ||
                                            d.reported_generations,
                                    )"
                                :key="d.date"
                                class="border-t"
                            >
                                <td class="px-4 py-2 tabular-nums">
                                    {{ d.date }}
                                </td>
                                <td class="px-4 py-2 text-right tabular-nums">
                                    {{ money(d.recorded_cost) }}
                                    <span class="text-xs text-muted-foreground"
                                        >({{ d.recorded_generations }})</span
                                    >
                                </td>
                                <td class="px-4 py-2 text-right tabular-nums">
                                    {{ money(d.reported_cost) }}
                                    <span class="text-xs text-muted-foreground"
                                        >({{ d.reported_generations }})</span
                                    >
                                </td>
                                <td
                                    :class="
                                        cn(
                                            'px-4 py-2 text-right tabular-nums',
                                            d.difference !== 0 &&
                                                'font-medium text-amber-700 dark:text-amber-400',
                                        )
                                    "
                                >
                                    {{
                                        d.difference === 0
                                            ? '✓'
                                            : money(d.difference)
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </section>

        <!-- Per day -->
        <section aria-labelledby="per-day">
            <h2 id="per-day" class="mb-3 font-medium">Per day</h2>
            <div class="max-h-[28rem] overflow-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead
                        class="sticky top-0 bg-muted text-left text-muted-foreground"
                    >
                        <tr>
                            <th class="px-4 py-2 font-medium">Day</th>
                            <th class="px-4 py-2 text-right font-medium">
                                Images
                            </th>
                            <th class="px-4 py-2 text-right font-medium">
                                Charged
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
                            v-for="d in daily"
                            :key="d.date"
                            :class="
                                cn(
                                    'border-t',
                                    d.generations === 0 &&
                                        'text-muted-foreground',
                                )
                            "
                        >
                            <td class="px-4 py-2 tabular-nums">{{ d.date }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">
                                {{ d.generations }}
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">
                                {{ money(d.charged) }}
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">
                                {{ money(d.provider_cost) }}
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">
                                {{ money(d.profit) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Per user -->
        <section aria-labelledby="per-user">
            <h2 id="per-user" class="mb-3 font-medium">Per user</h2>
            <div
                v-if="report.users.length === 0"
                class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
            >
                No succeeded generations in this range.
            </div>
            <div v-else class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th class="px-4 py-2 font-medium">User</th>
                            <th class="px-4 py-2 text-right font-medium">
                                Images
                            </th>
                            <th class="px-4 py-2 text-right font-medium">
                                Charged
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
                            v-for="u in report.users"
                            :key="u.id"
                            class="border-t"
                        >
                            <td class="px-4 py-2">
                                {{ u.name }}
                                <div class="text-xs text-muted-foreground">
                                    {{ u.email }}
                                </div>
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">
                                {{ u.generations }}
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">
                                {{ money(u.charged) }}
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">
                                {{ money(u.provider_cost) }}
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">
                                {{ money(u.profit) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
