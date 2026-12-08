<script setup lang="ts">
import { Form, Head, Link, usePoll } from '@inertiajs/vue3';
import { ArrowLeft, ExternalLink, RotateCcw, Paintbrush } from '@lucide/vue';
import { computed, watch } from 'vue';
import GenerationPreview from '@/components/generations/GenerationPreview.vue';
import StatusBadge from '@/components/generations/StatusBadge.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { estimateRange, formatWhen, isInFlight } from '@/lib/generations';
import { formatMoney } from '@/lib/money';
import { create, index, show, submit } from '@/routes/generations';
import type { Generation } from '@/types/generations';

const props = defineProps<{ generation: Generation }>();

defineOptions({
    layout: (props: { generation: Generation }) => ({
        breadcrumbs: [
            { title: 'History', href: index() },
            { title: 'Generation', href: show(props.generation.reference) },
        ],
    }),
});

const g = computed(() => props.generation);

// While in flight, re-read our record (not the provider) so a webhook's
// update appears without a refresh.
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

        <div class="grid gap-6 lg:grid-cols-[1fr_320px]">
            <div class="overflow-hidden rounded-xl border">
                <GenerationPreview :generation="g" link-image />
            </div>

            <aside class="space-y-4">
                <div class="flex items-center justify-between">
                    <h1 class="text-lg font-semibold">Summary</h1>
                    <StatusBadge :status="g.status" />
                </div>

                <Alert v-if="g.can_retry && g.error" variant="destructive">
                    <AlertTitle>Not submitted</AlertTitle>
                    <AlertDescription>{{ g.error }}</AlertDescription>
                </Alert>

                <Form
                    v-if="g.can_retry"
                    v-bind="submit.form(g.reference)"
                    v-slot="{ processing }"
                >
                    <Button type="submit" class="w-full" :disabled="processing">
                        <Spinner v-if="processing" />
                        <RotateCcw v-else />
                        Try again
                    </Button>
                    <p class="mt-2 text-xs text-muted-foreground">
                        Trying again re-sends this same request, so you can't be
                        charged twice.
                    </p>
                </Form>

                <dl class="divide-y rounded-xl border text-sm">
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
                    <div class="grid grid-cols-2 gap-2 p-4">
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Estimated
                            </dt>
                            <dd class="tabular-nums">{{ estimateRange(g) }}</dd>
                        </div>
                        <div class="text-right">
                            <dt class="text-xs text-muted-foreground">
                                Actual
                            </dt>
                            <dd
                                class="font-semibold tabular-nums"
                                data-test="actual"
                            >
                                <template v-if="g.actual_cost !== null">
                                    {{ formatMoney(g.actual_cost, g.currency) }}
                                    <span
                                        v-if="g.status === 'failed'"
                                        class="block text-xs font-normal text-muted-foreground"
                                        >Not charged</span
                                    >
                                </template>
                                <span
                                    v-else
                                    class="font-normal text-muted-foreground"
                                    >When finished</span
                                >
                            </dd>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2 p-4 text-xs">
                        <div>
                            <dt class="text-muted-foreground">Created</dt>
                            <dd>{{ formatWhen(g.created_at) }}</dd>
                        </div>
                        <div v-if="g.completed_at" class="text-right">
                            <dt class="text-muted-foreground">Finished</dt>
                            <dd>{{ formatWhen(g.completed_at) }}</dd>
                        </div>
                    </div>
                </dl>

                <Button as-child variant="outline" class="w-full">
                    <Link :href="create()"><Paintbrush /> New image</Link>
                </Button>
            </aside>
        </div>
    </div>
</template>
