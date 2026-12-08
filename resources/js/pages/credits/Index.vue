<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Info, Wallet } from '@lucide/vue';
import { computed, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatWhen } from '@/lib/generations';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';
import { index, store } from '@/routes/credits';
import { show } from '@/routes/generations';
import type { CreditTransaction } from '@/types/credits';
import type { Paginated } from '@/types/generations';

const props = defineProps<{
    presets: string[];
    limits: { min: string; max: string };
    purchaseKey: string;
    transactions: Paginated<CreditTransaction>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Credits', href: index() }],
    },
});

const page = usePage();
const credits = computed(() => page.props.credits);

const form = useForm({
    amount: props.presets[1] ?? props.presets[0] ?? '10.00',
    key: props.purchaseKey,
});

// A new key arrives with each reload after a purchase.
watch(
    () => props.purchaseKey,
    (key) => (form.key = key),
);

const amountLabel = (amount: string) =>
    formatMoney(
        Math.round(Number(amount) * 1e9),
        credits.value?.currency ?? 'USD',
    );

function buy() {
    form.submit(store(), { preserveScroll: true });
}
</script>

<template>
    <Head title="Credits" />

    <div class="mx-auto w-full max-w-6xl space-y-8 p-4 md:p-6">
        <Heading
            title="Credits"
            description="Each image is paid from your credits. One credit is one US dollar."
        />

        <!-- Balance -->
        <section
            v-if="credits"
            class="grid gap-4 sm:grid-cols-3"
            aria-label="Balance"
        >
            <div class="rounded-xl border bg-card p-5">
                <p class="text-sm text-muted-foreground">Available</p>
                <p
                    class="mt-1 text-3xl font-semibold tracking-tight tabular-nums"
                    data-test="available"
                >
                    {{ formatMoney(credits.available, credits.currency) }}
                </p>
            </div>
            <div class="rounded-xl border bg-card p-5">
                <p class="text-sm text-muted-foreground">Balance</p>
                <p class="mt-1 text-xl font-semibold tabular-nums">
                    {{ formatMoney(credits.balance, credits.currency) }}
                </p>
            </div>
            <div class="rounded-xl border bg-card p-5">
                <p class="text-sm text-muted-foreground">
                    Held for running images
                </p>
                <p class="mt-1 text-xl font-semibold tabular-nums">
                    {{ formatMoney(credits.reserved, credits.currency) }}
                </p>
            </div>
        </section>

        <!-- Buy -->
        <section class="rounded-xl border bg-card p-5" aria-labelledby="buy">
            <h2 id="buy" class="font-medium">Buy credits</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                This is a demo: no payment is taken.
            </p>

            <form class="mt-4 space-y-4" @submit.prevent="buy">
                <div class="flex flex-wrap gap-2" role="radiogroup">
                    <button
                        v-for="preset in presets"
                        :key="preset"
                        type="button"
                        role="radio"
                        :aria-checked="form.amount === preset"
                        :class="
                            cn(
                                'rounded-lg border px-4 py-2 text-sm font-medium tabular-nums transition-colors hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none',
                                form.amount === preset &&
                                    'border-primary bg-accent',
                            )
                        "
                        @click="form.amount = preset"
                    >
                        {{ amountLabel(preset) }}
                    </button>
                </div>

                <div class="grid max-w-xs gap-2">
                    <Label for="amount">Or enter an amount</Label>
                    <Input
                        id="amount"
                        v-model="form.amount"
                        inputmode="decimal"
                        autocomplete="off"
                        :aria-invalid="!!form.errors.amount"
                    />
                    <p class="text-xs text-muted-foreground">
                        Between {{ amountLabel(limits.min) }} and
                        {{ amountLabel(limits.max) }}.
                    </p>
                    <InputError :message="form.errors.amount" />
                    <InputError :message="form.errors.key" />
                </div>

                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    <Wallet v-else />
                    Buy credits
                </Button>
            </form>
        </section>

        <!-- Ledger -->
        <section aria-labelledby="activity">
            <h2 id="activity" class="mb-3 font-medium">Activity</h2>

            <div
                v-if="transactions.data.length === 0"
                class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
            >
                No credit activity yet.
            </div>

            <div v-else class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th class="px-4 py-2 font-medium">When</th>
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
                            v-for="t in transactions.data"
                            :key="t.id"
                            class="border-t"
                        >
                            <td class="px-4 py-2 whitespace-nowrap">
                                {{ formatWhen(t.created_at) }}
                            </td>
                            <td class="max-w-md px-4 py-2">
                                <Link
                                    v-if="t.generation"
                                    :href="show(t.generation.reference)"
                                    class="line-clamp-1 underline-offset-4 hover:underline"
                                    :title="t.generation.prompt"
                                >
                                    {{ t.description }}:
                                    {{ t.generation.prompt }}
                                </Link>
                                <span v-else>{{ t.description }}</span>
                            </td>
                            <td
                                :class="
                                    cn(
                                        'px-4 py-2 text-right whitespace-nowrap tabular-nums',
                                        t.amount > 0 &&
                                            'text-emerald-700 dark:text-emerald-400',
                                    )
                                "
                            >
                                {{ t.amount > 0 ? '+' : ''
                                }}{{ formatMoney(t.amount, t.currency) }}
                            </td>
                            <td
                                class="px-4 py-2 text-right whitespace-nowrap tabular-nums"
                            >
                                {{ formatMoney(t.balance_after, t.currency) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <nav
                v-if="transactions.meta.last_page > 1"
                class="mt-4 flex items-center justify-between text-sm"
            >
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="!transactions.links.prev"
                    as-child
                >
                    <Link :href="transactions.links.prev ?? '#'" preserve-scroll
                        >Previous</Link
                    >
                </Button>
                <span class="text-muted-foreground"
                    >Page {{ transactions.meta.current_page }} of
                    {{ transactions.meta.last_page }}</span
                >
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="!transactions.links.next"
                    as-child
                >
                    <Link :href="transactions.links.next ?? '#'" preserve-scroll
                        >Next</Link
                    >
                </Button>
            </nav>

            <p class="mt-3 flex gap-2 text-xs text-muted-foreground">
                <Info class="mt-0.5 size-3.5 shrink-0" />
                Images are charged their actual cost when they finish. While one
                is running, its maximum price is held so you can't overspend.
                Failed images are never charged.
            </p>
        </section>
    </div>
</template>
