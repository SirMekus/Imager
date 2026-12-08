<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { Paintbrush, Palette } from '@lucide/vue';
import { watch } from 'vue';
import GenerationPreview from '@/components/generations/GenerationPreview.vue';
import StatusBadge from '@/components/generations/StatusBadge.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { estimateRange, formatWhen } from '@/lib/generations';
import { formatMoney } from '@/lib/money';
import { create, index, show } from '@/routes/generations';
import type { Generation, MoneyTotal, Paginated } from '@/types/generations';

const props = defineProps<{
    generations: Paginated<Generation>;
    hasInFlight: boolean;
    totals: { spent: MoneyTotal[] };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'History', href: index() }],
    },
});

// Live status: reload just the data while anything is queued or processing.
const { start, stop } = usePoll(
    3000,
    { only: ['generations', 'hasInFlight', 'totals'] },
    { autoStart: false },
);

watch(
    () => props.hasInFlight,
    (live) => (live ? start() : stop()),
    { immediate: true },
);
</script>

<template>
    <Head title="History" />

    <div class="mx-auto w-full max-w-6xl p-4 md:p-6">
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <Heading
                class="!mb-0"
                title="Your generations"
                description="Status updates live. Finished images are saved to your account."
            />
            <div class="flex items-center gap-4">
                <div class="text-right text-sm">
                    <div class="text-muted-foreground">Total spent</div>
                    <div
                        v-for="total in totals.spent"
                        :key="total.currency"
                        class="font-semibold tabular-nums"
                    >
                        {{ formatMoney(total.amount, total.currency) }}
                    </div>
                    <div
                        v-if="totals.spent.length === 0"
                        class="font-semibold tabular-nums"
                    >
                        —
                    </div>
                </div>
                <Button as-child>
                    <Link :href="create()"><Paintbrush /> New image</Link>
                </Button>
            </div>
        </div>

        <div
            v-if="generations.data.length === 0"
            class="flex flex-col items-center gap-3 rounded-xl border border-dashed p-12 text-center"
        >
            <Palette class="size-8 text-muted-foreground" />
            <p class="font-medium">No generations yet</p>
            <p class="text-sm text-muted-foreground">
                Your images and what they cost will show up here.
            </p>
            <Button as-child variant="outline" class="mt-2">
                <Link :href="create()">Generate your first image</Link>
            </Button>
        </div>

        <ul v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="g in generations.data" :key="g.id">
                <Link
                    :href="show(g.reference)"
                    class="flex h-full flex-col overflow-hidden rounded-xl border bg-card transition-shadow hover:shadow-md focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                >
                    <GenerationPreview :generation="g" class="max-h-80" />

                    <div class="flex flex-1 flex-col gap-3 p-4">
                        <div class="flex items-start justify-between gap-2">
                            <p class="line-clamp-2 text-sm" :title="g.prompt">
                                {{ g.prompt }}
                            </p>
                            <StatusBadge :status="g.status" />
                        </div>

                        <div class="text-xs text-muted-foreground">
                            {{ g.size.replace('x', ' × ') }} ·
                            <span class="capitalize">{{ g.quality }}</span>
                            <template v-if="g.reference_images.length">
                                · {{ g.reference_images.length }} ref</template
                            >
                            · {{ formatWhen(g.created_at) }}
                        </div>

                        <dl
                            class="mt-auto grid grid-cols-2 gap-2 border-t pt-3 text-sm"
                        >
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Estimated
                                </dt>
                                <dd class="tabular-nums">
                                    {{ estimateRange(g) }}
                                </dd>
                            </div>
                            <div class="text-right">
                                <dt class="text-xs text-muted-foreground">
                                    Actual
                                </dt>
                                <dd
                                    class="font-medium tabular-nums"
                                    data-test="actual"
                                >
                                    <template v-if="g.actual_cost !== null">
                                        {{
                                            formatMoney(
                                                g.actual_cost,
                                                g.currency,
                                            )
                                        }}
                                        <span
                                            v-if="g.status === 'failed'"
                                            class="text-xs font-normal text-muted-foreground"
                                            >(not charged)</span
                                        >
                                    </template>
                                    <span
                                        v-else
                                        class="font-normal text-muted-foreground"
                                        >Pending</span
                                    >
                                </dd>
                            </div>
                        </dl>
                    </div>
                </Link>
            </li>
        </ul>

        <nav
            v-if="generations.meta.last_page > 1"
            class="mt-6 flex items-center justify-between text-sm"
        >
            <Button
                variant="outline"
                size="sm"
                :disabled="!generations.links.prev"
                as-child
            >
                <Link :href="generations.links.prev ?? '#'" preserve-scroll
                    >Previous</Link
                >
            </Button>
            <span class="text-muted-foreground"
                >Page {{ generations.meta.current_page }} of
                {{ generations.meta.last_page }}</span
            >
            <Button
                variant="outline"
                size="sm"
                :disabled="!generations.links.next"
                as-child
            >
                <Link :href="generations.links.next ?? '#'" preserve-scroll
                    >Next</Link
                >
            </Button>
        </nav>
    </div>
</template>
