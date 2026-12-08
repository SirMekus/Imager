<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, Palette, Receipt, ShieldCheck, Zap } from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import { formatMoneyRange } from '@/lib/money';
import { dashboard, login, register } from '@/routes';

// A real quote: "medium", square, for the sample prompt below.
const SAMPLE_PROMPT = 'A lighthouse on a cliff at dawn, oil painting';
const SAMPLE_QUOTE = formatMoneyRange(58_187_500, 86_337_500, 'USD');

const features = [
    {
        icon: Receipt,
        title: 'Know the price first',
        text: 'Every prompt shows its cost range before you press Generate.',
    },
    {
        icon: ShieldCheck,
        title: 'Failed images are free',
        text: 'You only pay for images that come back. Nothing else.',
    },
    {
        icon: Zap,
        title: 'Watch it happen',
        text: 'Status updates live, and every image is saved to your history.',
    },
];
</script>

<template>
    <Head title="Turn words into images" />

    <div class="flex min-h-screen flex-col bg-background text-foreground">
        <!-- Nav -->
        <header
            class="mx-auto flex w-full max-w-6xl items-center justify-between px-4 py-5 md:px-6"
        >
            <Link
                href="/"
                class="flex items-center gap-2 font-semibold tracking-tight"
            >
                <span
                    class="flex size-8 items-center justify-center rounded-md bg-primary text-primary-foreground"
                >
                    <AppLogoIcon class="size-5 fill-current" />
                </span>
                {{ $page.props.name }}
            </Link>

            <nav class="flex items-center gap-2">
                <Button v-if="$page.props.auth.user" as-child>
                    <Link :href="dashboard()">Open app</Link>
                </Button>
                <template v-else>
                    <Button variant="ghost" as-child>
                        <Link :href="login()">Log in</Link>
                    </Button>
                    <Button as-child>
                        <Link :href="register()">Get started</Link>
                    </Button>
                </template>
            </nav>
        </header>

        <!-- Hero -->
        <main
            class="mx-auto grid w-full max-w-6xl flex-1 items-center gap-12 px-4 py-10 md:px-6 lg:grid-cols-2 lg:py-16"
        >
            <section>
                <p
                    class="mb-4 inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium text-muted-foreground"
                >
                    <Palette class="size-3.5" /> AI image generation, priced
                    honestly
                </p>
                <h1
                    class="text-4xl font-semibold tracking-tight text-balance sm:text-5xl lg:text-6xl"
                >
                    Type it.
                    <span
                        class="bg-gradient-to-r from-amber-500 via-rose-500 to-violet-600 bg-clip-text text-transparent"
                        >See it.</span
                    >
                    Pay only when it works.
                </h1>
                <p
                    class="mt-5 max-w-xl text-lg text-pretty text-muted-foreground"
                >
                    Describe any image and get it back in seconds. You see the
                    cost before you start, and you're never charged for a failed
                    image.
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <Button v-if="$page.props.auth.user" size="lg" as-child>
                        <Link :href="dashboard()"
                            >Generate an image <ArrowRight
                        /></Link>
                    </Button>
                    <template v-else>
                        <Button size="lg" as-child>
                            <Link :href="register()"
                                >Start creating <ArrowRight
                            /></Link>
                        </Button>
                        <Button size="lg" variant="outline" as-child>
                            <Link :href="login()">I have an account</Link>
                        </Button>
                    </template>
                </div>
            </section>

            <!-- Sample: prompt, quote and result -->
            <section
                aria-label="Example generation"
                class="relative mx-auto w-full max-w-md"
            >
                <div
                    aria-hidden="true"
                    class="absolute -inset-6 -z-10 rounded-[2rem] bg-gradient-to-br from-amber-400/25 via-rose-400/20 to-violet-500/25 blur-2xl"
                />
                <div
                    class="overflow-hidden rounded-2xl border bg-card shadow-xl"
                >
                    <!-- The "image": a dawn lighthouse drawn in SVG -->
                    <svg
                        viewBox="0 0 400 300"
                        role="img"
                        aria-label="Generated image: a lighthouse on a cliff at dawn"
                        class="block aspect-[4/3] w-full"
                    >
                        <defs>
                            <linearGradient
                                id="sky"
                                x1="0"
                                y1="0"
                                x2="0"
                                y2="1"
                            >
                                <stop offset="0" stop-color="#4c1d95" />
                                <stop offset="0.45" stop-color="#e11d48" />
                                <stop offset="0.8" stop-color="#f59e0b" />
                                <stop offset="1" stop-color="#fde68a" />
                            </linearGradient>
                            <linearGradient
                                id="sea"
                                x1="0"
                                y1="0"
                                x2="0"
                                y2="1"
                            >
                                <stop offset="0" stop-color="#7c3aed" />
                                <stop offset="1" stop-color="#1e1b4b" />
                            </linearGradient>
                            <radialGradient id="beam" cx="0" cy="0.5" r="1">
                                <stop
                                    offset="0"
                                    stop-color="#fef3c7"
                                    stop-opacity="0.7"
                                />
                                <stop
                                    offset="1"
                                    stop-color="#fef3c7"
                                    stop-opacity="0"
                                />
                            </radialGradient>
                        </defs>
                        <rect width="400" height="300" fill="url(#sky)" />
                        <circle cx="120" cy="205" r="42" fill="#fde68a" />
                        <rect
                            y="200"
                            width="400"
                            height="100"
                            fill="url(#sea)"
                        />
                        <path
                            d="M60 212h120M90 228h70M40 246h90M200 236h60"
                            stroke="#fde68a"
                            stroke-opacity="0.5"
                            stroke-width="3"
                            stroke-linecap="round"
                        />
                        <path
                            d="M250 300 L262 196 Q300 170 340 182 L400 176 L400 300 Z"
                            fill="#1c1917"
                        />
                        <polygon
                            points="226,140 334,104 334,148"
                            fill="url(#beam)"
                        />
                        <path
                            d="M300 186 L306 112 L322 112 L328 186 Z"
                            fill="#f5f5f4"
                        />
                        <path
                            d="M302.6 158 L325.4 158 L326.2 168 L301.8 168 Z"
                            fill="#dc2626"
                        />
                        <path
                            d="M304.6 130 L323.4 130 L324 140 L304 140 Z"
                            fill="#dc2626"
                        />
                        <rect
                            x="302"
                            y="98"
                            width="24"
                            height="14"
                            fill="#fde047"
                        />
                        <path d="M298 98 L314 84 L330 98 Z" fill="#1c1917" />
                    </svg>

                    <div class="space-y-3 p-5">
                        <p class="text-sm">
                            <span class="text-muted-foreground">Prompt:</span>
                            {{ SAMPLE_PROMPT }}
                        </p>
                        <div
                            class="flex items-center justify-between gap-3 border-t pt-3 text-sm"
                        >
                            <span class="text-muted-foreground"
                                >Square · Medium</span
                            >
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/10 px-2.5 py-0.5 text-xs font-medium text-emerald-700 dark:text-emerald-400"
                            >
                                <span
                                    class="size-1.5 rounded-full bg-current"
                                />
                                Succeeded
                            </span>
                        </div>
                        <div class="flex items-baseline justify-between">
                            <span class="text-xs text-muted-foreground"
                                >Quoted before generating</span
                            >
                            <span class="font-semibold tabular-nums">{{
                                SAMPLE_QUOTE
                            }}</span>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <!-- Features -->
        <section
            class="mx-auto grid w-full max-w-6xl gap-4 px-4 pb-16 sm:grid-cols-3 md:px-6"
        >
            <div
                v-for="f in features"
                :key="f.title"
                class="rounded-xl border bg-card p-5"
            >
                <component :is="f.icon" class="mb-3 size-5 text-primary" />
                <h2 class="font-medium">{{ f.title }}</h2>
                <p class="mt-1 text-sm text-muted-foreground">{{ f.text }}</p>
            </div>
        </section>

        <footer
            class="mx-auto w-full max-w-6xl border-t px-4 py-6 text-sm text-muted-foreground md:px-6"
        >
            © {{ new Date().getFullYear() }} {{ $page.props.name }}
        </footer>
    </div>
</template>
