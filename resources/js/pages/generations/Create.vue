<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ImagePlus, Info, Plus, Paintbrush, Wallet, X } from '@/icons';
import { watchDebounced } from '@vueuse/core';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatMoney, formatMoneyRange } from '@/lib/money';
import { cn } from '@/lib/utils';
import { index as credits } from '@/routes/credits';
import { create, estimate, store } from '@/routes/generations';
import type { Estimate } from '@/types/generations';

const props = defineProps<{
    sizes: string[];
    qualities: string[];
    minPromptLength: number;
    maxReferenceImages: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Generate', href: create() }],
    },
});

const MAX_PROMPT = 4000;
const REFERENCE_PLACEHOLDER = 'https://example.com/style.png';

const form = useForm({
    prompt: '',
    size: '1024x1024',
    quality: 'medium',
    reference_images: [] as string[],
});

const sizeLabels: Record<string, string> = {
    '1024x1024': 'Square',
    '1536x1024': 'Landscape',
    '1024x1536': 'Portrait',
};

const qualityOrder = ['low', 'medium', 'high'];
const qualities = computed(() =>
    [...props.qualities].sort(
        (a, b) => qualityOrder.indexOf(a) - qualityOrder.indexOf(b),
    ),
);

// Counts whole characters after trimming, the same way the server does.
const promptReady = computed(
    () => [...form.prompt.trim()].length >= props.minPromptLength,
);

const quote = ref<Estimate | null>(null);
const quoteLoading = ref(false);
let inflight: AbortController | null = null;

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

// The price comes from the server (via the provider), so the browser never
// needs to know how a particular provider prices images.
async function refreshQuote() {
    inflight?.abort();
    inflight = null;

    // Nothing worth pricing yet, so don't call the server.
    if (!promptReady.value) {
        quote.value = null;
        quoteLoading.value = false;

        return;
    }

    const request = new AbortController();
    inflight = request;
    quoteLoading.value = true;

    try {
        const response = await fetch(estimate.url(), {
            method: 'POST',
            signal: request.signal,
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify({
                prompt: form.prompt,
                size: form.size,
                quality: form.quality,
                // Only count URLs that look complete, so typing doesn't flash errors.
                reference_images: form.reference_images.filter((u) =>
                    /^https?:\/\/\S+\.\S+/.test(u.trim()),
                ),
            }),
        });

        if (response.ok) {
            quote.value = (await response.json()) as Estimate;
        }
    } catch (e) {
        if ((e as Error).name !== 'AbortError') {
            quote.value = null;
        }
    } finally {
        // A cancelled request must not clear the state of the one replacing it.
        if (inflight === request) {
            quoteLoading.value = false;
        }
    }
}

watchDebounced(
    () => [form.prompt, form.size, form.quality, [...form.reference_images]],
    refreshQuote,
    { debounce: 300, deep: true },
);

const fmtRange = (min: number, max: number) =>
    quote.value ? formatMoneyRange(min, max, quote.value.currency) : '—';

function aspectStyle(size: string) {
    const [w, h] = size.split('x').map(Number);

    return { aspectRatio: `${w} / ${h}` };
}

function addReference() {
    if (form.reference_images.length < props.maxReferenceImages) {
        form.reference_images.push('');
    }
}

function removeReference(i: number) {
    form.reference_images.splice(i, 1);
}

function referenceError(i: number): string | undefined {
    return (form.errors as Record<string, string | undefined>)[
        `reference_images.${i}`
    ];
}

const page = usePage();

// The maximum price is held while an image runs, so it must fit in what's available.
const shortfall = computed(() => {
    const c = page.props.credits;

    if (!c || !quote.value || quote.value.currency !== c.currency) {
        return 0;
    }

    return Math.max(0, quote.value.max - c.available);
});

const canAfford = computed(() => shortfall.value === 0);

// Set by the server if the balance changed between the quote and the submit.
const creditsError = computed(
    () => (form.errors as Record<string, string | undefined>).credits,
);

function submit() {
    if (form.processing || !promptReady.value || !canAfford.value) {
        return;
    }

    form.submit(store());
}
</script>

<template>
    <Head title="Generate" />

    <div class="mx-auto w-full max-w-6xl p-4 md:p-6">
        <Heading
            title="Generate an image"
            description="Describe what you want, pick a size and quality, and we'll render it."
        />

        <form
            class="grid gap-6 lg:grid-cols-[1fr_340px]"
            @submit.prevent="submit"
        >
            <div class="space-y-6">
                <!-- Prompt -->
                <div class="grid gap-2">
                    <div class="flex items-baseline justify-between">
                        <Label for="prompt">Prompt</Label>
                        <span
                            :class="
                                cn(
                                    'text-xs text-muted-foreground tabular-nums',
                                    form.prompt.length > MAX_PROMPT &&
                                        'text-destructive',
                                )
                            "
                        >
                            {{ form.prompt.length.toLocaleString() }} /
                            {{ MAX_PROMPT.toLocaleString() }}
                        </span>
                    </div>
                    <textarea
                        id="prompt"
                        v-model="form.prompt"
                        v-focus
                        rows="6"
                        :maxlength="MAX_PROMPT"
                        placeholder="A lighthouse on a cliff at dawn, oil painting"
                        :aria-invalid="!!form.errors.prompt"
                        class="w-full resize-y rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm dark:bg-input/30"
                        @keydown.meta.enter="submit"
                        @keydown.ctrl.enter="submit"
                    />
                    <InputError :message="form.errors.prompt" />
                </div>

                <!-- Size -->
                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-sm font-medium">Size</legend>
                    <div class="grid grid-cols-3 gap-3">
                        <label
                            v-for="size in sizes"
                            :key="size"
                            :class="
                                cn(
                                    'flex cursor-pointer flex-col items-center gap-2 rounded-lg border p-3 transition-colors hover:bg-accent has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50',
                                    form.size === size &&
                                        'border-primary bg-accent',
                                )
                            "
                        >
                            <input
                                v-model="form.size"
                                type="radio"
                                name="size"
                                :value="size"
                                class="sr-only"
                            />
                            <div class="flex h-12 items-center">
                                <div
                                    class="h-full max-h-12 max-w-12 rounded-sm border-2 border-current opacity-60"
                                    :style="aspectStyle(size)"
                                />
                            </div>
                            <span class="text-sm font-medium">{{
                                sizeLabels[size] ?? size
                            }}</span>
                            <span
                                class="text-xs text-muted-foreground tabular-nums"
                                >{{ size.replace('x', ' × ') }}</span
                            >
                        </label>
                    </div>
                    <InputError :message="form.errors.size" />
                </fieldset>

                <!-- Quality -->
                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-sm font-medium">Quality</legend>
                    <div
                        class="inline-flex w-full rounded-lg border p-1 sm:w-auto"
                        role="radiogroup"
                    >
                        <label
                            v-for="q in qualities"
                            :key="q"
                            :class="
                                cn(
                                    'flex-1 cursor-pointer rounded-md px-4 py-1.5 text-center text-sm capitalize transition-colors has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50 sm:flex-none',
                                    form.quality === q
                                        ? 'bg-primary text-primary-foreground'
                                        : 'hover:bg-accent',
                                )
                            "
                        >
                            <input
                                v-model="form.quality"
                                type="radio"
                                name="quality"
                                :value="q"
                                class="sr-only"
                            />
                            {{ q }}
                        </label>
                    </div>
                    <InputError :message="form.errors.quality" />
                </fieldset>

                <!-- Reference images -->
                <div class="grid gap-2">
                    <div class="flex items-center justify-between">
                        <Label
                            >Reference images
                            <span class="font-normal text-muted-foreground"
                                >(optional)</span
                            ></Label
                        >
                        <span class="text-xs text-muted-foreground"
                            >{{ form.reference_images.length }} /
                            {{ maxReferenceImages }}</span
                        >
                    </div>
                    <div
                        v-for="(url, idx) in form.reference_images"
                        :key="idx"
                        class="grid gap-1"
                    >
                        <div class="flex gap-2">
                            <Input
                                :model-value="url"
                                @update:model-value="
                                    (v: string | number) =>
                                        (form.reference_images[idx] = String(v))
                                "
                                type="url"
                                inputmode="url"
                                :placeholder="REFERENCE_PLACEHOLDER"
                                :aria-invalid="!!referenceError(idx)"
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Remove reference image ${idx + 1}`"
                                @click="removeReference(idx)"
                            >
                                <X />
                            </Button>
                        </div>
                        <InputError :message="referenceError(idx)" />
                    </div>
                    <Button
                        v-if="form.reference_images.length < maxReferenceImages"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="w-fit"
                        @click="addReference"
                    >
                        <Plus /> Add reference URL
                    </Button>
                    <InputError :message="form.errors.reference_images" />
                </div>
            </div>

            <!-- Cost -->
            <aside class="lg:sticky lg:top-4 lg:self-start">
                <div class="rounded-xl border bg-card p-5 shadow-xs">
                    <p class="text-sm text-muted-foreground">Estimated cost</p>
                    <p
                        :class="
                            cn(
                                'mt-1 text-3xl font-semibold tracking-tight tabular-nums transition-opacity',
                                quoteLoading && 'opacity-60',
                            )
                        "
                        data-test="estimate"
                    >
                        {{ quote ? fmtRange(quote.min, quote.max) : '—' }}
                    </p>
                    <p
                        v-if="!promptReady"
                        class="mt-1 text-xs text-muted-foreground"
                    >
                        Type at least {{ minPromptLength }} characters to see
                        the price.
                    </p>

                    <table
                        v-if="quote?.lines.length"
                        class="mt-4 w-full text-sm"
                    >
                        <tbody>
                            <tr
                                v-for="line in quote.lines"
                                :key="line.label"
                                class="border-t first:border-t-0"
                            >
                                <td class="py-1.5">
                                    {{ line.label }}
                                    <div class="text-xs text-muted-foreground">
                                        {{ line.detail }}
                                    </div>
                                </td>
                                <td class="py-1.5 text-right tabular-nums">
                                    {{ fmtRange(line.min, line.max) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <p
                        class="mt-4 flex gap-2 text-xs leading-relaxed text-muted-foreground"
                    >
                        <Info class="mt-0.5 size-3.5 shrink-0" />
                        <span>
                            Part of the cost is only known once the image is
                            done, so you'll be charged the actual cost, which
                            lands in this range. Failed generations are free.
                        </span>
                    </p>

                    <div
                        v-if="!canAfford || creditsError"
                        class="mt-5 rounded-lg border border-destructive/40 bg-destructive/5 p-3 text-sm"
                        role="alert"
                        data-test="insufficient-credits"
                    >
                        <p>
                            {{
                                creditsError ??
                                'You need more credits for this image.'
                            }}
                        </p>
                        <p
                            v-if="page.props.credits"
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            Available:
                            {{
                                formatMoney(
                                    page.props.credits.available,
                                    page.props.credits.currency,
                                )
                            }}
                        </p>
                        <Button
                            as-child
                            size="sm"
                            variant="outline"
                            class="mt-2"
                        >
                            <Link :href="credits()"
                                ><Wallet /> Buy credits</Link
                            >
                        </Button>
                    </div>

                    <Button
                        type="submit"
                        class="mt-5 w-full"
                        :disabled="
                            form.processing || !promptReady || !canAfford
                        "
                    >
                        <Spinner v-if="form.processing" />
                        <Paintbrush v-else />
                        Generate
                    </Button>
                    <p
                        v-if="quote"
                        class="mt-2 text-center text-xs text-muted-foreground"
                    >
                        <ImagePlus class="inline size-3" /> Up to
                        {{ formatMoney(quote.max, quote.currency) }}
                    </p>
                </div>
            </aside>
        </form>
    </div>
</template>
