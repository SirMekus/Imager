<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChartColumn, LogOut, SquareTerminal } from '@lucide/vue';
import { computed } from 'vue';
import { Toaster } from '@/components/ui/sonner';
import { logout } from '@/routes';
import { report } from '@/routes/admin';

// A layout of its own: a dark, terminal-style shell with no sidebar, so the
// console feels like an operator tool rather than part of the app.
const page = usePage();
const userName = computed(() => page.props.auth.user?.name);
</script>

<template>
    <div class="dark min-h-svh bg-zinc-950 text-zinc-100">
        <header
            class="sticky top-0 z-10 border-b border-zinc-800 bg-zinc-950/90 backdrop-blur"
        >
            <div
                class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3"
            >
                <div class="flex items-center gap-2.5">
                    <SquareTerminal class="size-5 text-emerald-400" />
                    <span class="font-mono text-sm tracking-tight">
                        imager<span class="text-zinc-500">:</span>console
                    </span>
                </div>

                <nav class="flex items-center gap-1 text-sm">
                    <span class="mr-2 hidden text-zinc-500 sm:inline">
                        {{ userName }}
                    </span>
                    <Link
                        :href="report()"
                        class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-zinc-300 hover:bg-zinc-800 hover:text-zinc-50"
                    >
                        <ChartColumn class="size-4" />
                        Admin report
                    </Link>
                    <Link
                        :href="logout()"
                        as="button"
                        class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-zinc-300 hover:bg-zinc-800 hover:text-zinc-50"
                    >
                        <LogOut class="size-4" />
                        Log out
                    </Link>
                </nav>
            </div>
        </header>

        <main class="mx-auto max-w-6xl px-4 py-8">
            <slot />
        </main>

        <Toaster />
    </div>
</template>
