<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { ArrowLeft, ExternalLink } from '@lucide/vue';
import { computed, watch } from 'vue';
import GenerationPreview from '@/components/generations/GenerationPreview.vue';
import StatusBadge from '@/components/generations/StatusBadge.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { estimateRange, formatWhen, isInFlight } from '@/lib/generations';
import { formatMoney } from '@/lib/money';
import { index, show } from '@/routes/admin/generations';
import type { AdminGeneration } from '@/types/generations';

const props = defineProps<{ generation: AdminGeneration }>();

defineOptions({
    layout: (props: { generation: AdminGeneration }) => ({
        breadcrumbs: [
            { title: 'All generations', href: index() },
            { title: 'Generation', href: show(props.generation.reference) },
        ],
    }),
});

const g = computed(() => props.generation);

const money = (amount: number | null) =>
    amount === null ? '—' : formatMoney(amount, g.value.currency);

const usage = computed(() =>
    Object.entries(g.value.usage).filter(([, count]) => count > 0),
);

const { start, stop } = usePoll(
    3000,
    { only: ['generation'] },
    { autoStart: false },
);
watch(
    () => isInFlight(props.generation),
    (live) => (live ? start() : stop()),
    { immediate: true },
);
</script>

<template>
    <Head title="Generation" />

    <div class="mx-auto w-full max-w-5xl p-4 md:p-6">
        <Link
            :href="index()"
            class="mb-4 inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
        >
            <ArrowLeft class="size-4" /> All generations
        </Link>

        <div class="grid gap-6 lg:grid-cols-[1fr_340px]">
            <div class="overflow-hidden rounded-xl border">
                <GenerationPreview :generation="g" link-image />
            </div>

            <aside class="space-y-4">
                <div class="flex items-center justify-between">
                    <h1 class="text-lg font-semibold">Details</h1>
                    <StatusBadge :status="g.status" />
                </div>

                <Alert v-if="g.error" variant="destructive">
                    <AlertTitle>
                        {{ g.status === 'failed' ? 'Failed' : 'Not submitted' }}
                        <span
                            v-if="g.error_code"
                            class="font-mono text-xs font-normal"
                            >({{ g.error_code }})</span
                        >
                    </AlertTitle>
                    <AlertDescription>{{ g.error }}</AlertDescription>
                </Alert>

                <dl class="divide-y rounded-xl border text-sm">
                    <div class="grid gap-1 p-4">
                        <dt class="text-xs text-muted-foreground">User</dt>
                        <dd v-if="g.user">
                            {{ g.user.name }}
                            <span class="block text-xs text-muted-foreground">{{
                                g.user.email
                            }}</span>
                        </dd>
                        <dd v-else class="text-muted-foreground">
                            Deleted user
                        </dd>
                    </div>

                    <div class="grid gap-1 p-4">
                        <dt class="text-xs text-muted-foreground">Prompt</dt>
                        <dd class="whitespace-pre-line">{{ g.prompt }}</dd>
                    </div>

                    <div class="grid grid-cols-2 gap-2 p-4">
                        <div>
                            <dt class="text-xs text-muted-foreground">Size</dt>
                            <dd class="tabular-nums">
                                {{ g.size.replace('x', ' × ') }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Quality
                            </dt>
                            <dd class="capitalize">{{ g.quality }}</dd>
                        </div>
                    </div>

                    <div
                        v-if="g.reference_images.length"
                        class="grid gap-1 p-4"
                    >
                        <dt class="text-xs text-muted-foreground">
                            Reference images
                        </dt>
                        <dd
                            v-for="url in g.reference_images"
                            :key="url"
                            class="truncate"
                        >
                            <a
                                :href="url"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-1 underline-offset-2 hover:underline"
                                >{{ url }} <ExternalLink class="size-3"
                            /></a>
                        </dd>
                    </div>

                    <div class="grid grid-cols-2 gap-x-2 gap-y-3 p-4">
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Estimated
                            </dt>
                            <dd class="tabular-nums">{{ estimateRange(g) }}</dd>
                        </div>
                        <div class="text-right">
                            <dt class="text-xs text-muted-foreground">
                                Charged
                            </dt>
                            <dd class="font-semibold tabular-nums">
                                {{ money(g.actual_cost) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Provider cost
                            </dt>
                            <dd class="tabular-nums">
                                {{ money(g.provider_cost) }}
                            </dd>
                        </div>
                        <div class="text-right">
                            <dt class="text-xs text-muted-foreground">
                                Profit
                            </dt>
                            <dd class="font-semibold tabular-nums">
                                {{ money(g.profit) }}
                            </dd>
                        </div>
                    </div>

                    <div v-if="usage.length" class="grid gap-1 p-4">
                        <dt class="text-xs text-muted-foreground">
                            Token usage
                        </dt>
                        <dd
                            v-for="[name, count] in usage"
                            :key="name"
                            class="flex justify-between text-xs"
                        >
                            <span class="text-muted-foreground">{{
                                name.replaceAll('_', ' ')
                            }}</span>
                            <span class="tabular-nums">{{
                                count.toLocaleString()
                            }}</span>
                        </dd>
                    </div>

                    <div class="grid gap-2 p-4 text-xs">
                        <div class="flex justify-between gap-2">
                            <dt class="text-muted-foreground">Provider</dt>
                            <dd>{{ g.provider }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-muted-foreground">Reference</dt>
                            <dd class="truncate font-mono">
                                {{ g.reference }}
                            </dd>
                        </div>
                        <div
                            v-if="g.provider_reference"
                            class="flex justify-between gap-2"
                        >
                            <dt class="shrink-0 text-muted-foreground">
                                Provider ID
                            </dt>
                            <dd class="truncate font-mono">
                                {{ g.provider_reference }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-muted-foreground">Image</dt>
                            <dd>
                                {{
                                    g.image_stored
                                        ? 'Stored with us'
                                        : g.image_expired
                                          ? 'Provider link expired'
                                          : g.image_url
                                            ? 'Provider link (not stored yet)'
                                            : 'None'
                                }}
                            </dd>
                        </div>
                    </div>

                    <div class="grid gap-2 p-4 text-xs">
                        <div class="flex justify-between gap-2">
                            <dt class="text-muted-foreground">Created</dt>
                            <dd>{{ formatWhen(g.created_at) }}</dd>
                        </div>
                        <div
                            v-if="g.started_at"
                            class="flex justify-between gap-2"
                        >
                            <dt class="text-muted-foreground">Started</dt>
                            <dd>{{ formatWhen(g.started_at) }}</dd>
                        </div>
                        <div
                            v-if="g.completed_at"
                            class="flex justify-between gap-2"
                        >
                            <dt class="text-muted-foreground">Finished</dt>
                            <dd>{{ formatWhen(g.completed_at) }}</dd>
                        </div>
                        <div
                            v-if="g.last_synced_at"
                            class="flex justify-between gap-2"
                        >
                            <dt class="text-muted-foreground">
                                Last checked with provider
                            </dt>
                            <dd>{{ formatWhen(g.last_synced_at) }}</dd>
                        </div>
                    </div>
                </dl>
            </aside>
        </div>
    </div>
</template>
