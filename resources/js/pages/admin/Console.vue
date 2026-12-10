<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    ChevronRight,
    CornerDownLeft,
    DatabaseZap,
    Play,
    ShieldAlert,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { run as runRoute } from '@/routes/admin/console';
import type { ConsolePreset, ConsoleRun } from '@/types/console';

const props = defineProps<{
    presets: ConsolePreset[];
    runs: ConsoleRun[];
    recording: boolean;
}>();

const form = useForm({ command: '' });

// Key of the preset being run, or 'custom' for the typed command. Only one
// command runs at a time.
const running = ref<string | null>(null);

const groups = computed(() => {
    const byGroup = new Map<string, ConsolePreset[]>();
    for (const preset of props.presets) {
        byGroup.set(preset.group, [
            ...(byGroup.get(preset.group) ?? []),
            preset,
        ]);
    }

    return [...byGroup.entries()];
});

const latest = computed(() => props.runs[0] ?? null);
const earlier = computed(() => props.runs.slice(1));

function runPreset(preset: ConsolePreset) {
    if (running.value) {
        return;
    }
    if (
        preset.confirm &&
        !window.confirm(`Run "php artisan ${preset.command}" on this server?`)
    ) {
        return;
    }

    router.post(
        runRoute.url(),
        { preset: preset.key },
        {
            preserveScroll: true,
            onStart: () => (running.value = preset.key),
            onFinish: () => (running.value = null),
        },
    );
}

function runCustom() {
    if (running.value || form.command.trim() === '') {
        return;
    }

    form.post(runRoute.url(), {
        preserveScroll: true,
        onStart: () => (running.value = 'custom'),
        onFinish: () => (running.value = null),
    });
}

function formatTime(iso: string): string {
    return new Date(iso).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

function formatDuration(ms: number): string {
    return ms < 1000 ? `${ms} ms` : `${(ms / 1000).toFixed(1)} s`;
}
</script>

<template>
    <Head title="Console" />

    <div class="space-y-10">
        <section class="space-y-2">
            <h1 class="text-2xl font-semibold tracking-tight">Console</h1>
            <p class="max-w-2xl text-sm text-zinc-400">
                Run artisan commands on this server without shell access.
                Commands run inside the web request, so long ones may be cut off
                by the host. Every run is recorded below.
            </p>
        </section>

        <div
            v-if="!recording"
            class="flex items-start gap-3 rounded-lg border border-amber-500/30 bg-amber-500/10 p-4 text-sm text-amber-200"
        >
            <DatabaseZap class="mt-0.5 size-4 shrink-0" />
            <p>
                Runs aren't being recorded yet: the console_runs table doesn't
                exist, so migrations haven't run on this database. Use
                <strong>Run migrations</strong> below to create it. Until then,
                only the latest output is shown.
            </p>
        </div>

        <!-- Typed command -->
        <section class="space-y-3">
            <h2
                class="text-xs font-medium tracking-wider text-zinc-500 uppercase"
            >
                Run a command
            </h2>
            <form
                class="flex flex-col gap-2 sm:flex-row"
                @submit.prevent="runCustom"
            >
                <label
                    class="flex flex-1 items-center rounded-lg border border-zinc-800 bg-zinc-900 font-mono text-sm focus-within:border-emerald-500/60 focus-within:ring-2 focus-within:ring-emerald-500/20"
                >
                    <span class="pl-3 text-emerald-400 select-none">$</span>
                    <span class="pl-2 text-zinc-500 select-none"
                        >php artisan</span
                    >
                    <input
                        v-model="form.command"
                        type="text"
                        name="command"
                        autocomplete="off"
                        spellcheck="false"
                        placeholder="route:list --path=admin"
                        aria-label="Artisan command"
                        class="min-w-0 flex-1 bg-transparent px-2 py-2.5 text-zinc-100 placeholder:text-zinc-600 focus:outline-none"
                        :disabled="running !== null"
                    />
                </label>
                <button
                    type="submit"
                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-emerald-500 px-4 py-2.5 text-sm font-medium text-zinc-950 hover:bg-emerald-400 disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="running !== null || form.command.trim() === ''"
                >
                    <Spinner v-if="running === 'custom'" class="size-4" />
                    <CornerDownLeft v-else class="size-4" />
                    Run
                </button>
            </form>
            <InputError :message="form.errors.command" />
            <p class="flex items-start gap-1.5 text-xs text-zinc-500">
                <ShieldAlert class="mt-px size-3.5 shrink-0" />
                Artisan commands only. Commands that never end, wait for input,
                or wipe data (such as queue:work, tinker, db:wipe and
                migrate:fresh) are refused.
            </p>
        </section>

        <!-- One-click commands -->
        <section class="space-y-3">
            <h2
                class="text-xs font-medium tracking-wider text-zinc-500 uppercase"
            >
                Quick commands
            </h2>
            <div class="grid gap-6 md:grid-cols-2">
                <div v-for="[group, items] in groups" :key="group">
                    <h3 class="mb-2 text-sm font-medium text-zinc-300">
                        {{ group }}
                    </h3>
                    <ul
                        class="divide-y divide-zinc-800 overflow-hidden rounded-lg border border-zinc-800 bg-zinc-900/60"
                    >
                        <li
                            v-for="preset in items"
                            :key="preset.key"
                            class="flex items-start gap-3 p-3"
                        >
                            <div class="min-w-0 flex-1 space-y-1">
                                <p class="text-sm font-medium">
                                    {{ preset.label }}
                                </p>
                                <p class="text-xs text-zinc-400">
                                    {{ preset.description }}
                                </p>
                                <code
                                    class="block truncate font-mono text-xs text-zinc-500"
                                    >{{ preset.command }}</code
                                >
                            </div>
                            <button
                                type="button"
                                class="inline-flex shrink-0 items-center gap-1.5 rounded-md border border-zinc-700 px-2.5 py-1.5 text-xs font-medium text-zinc-200 hover:border-emerald-500/60 hover:text-emerald-300 disabled:cursor-not-allowed disabled:opacity-50"
                                :disabled="running !== null"
                                :aria-label="`Run ${preset.label}`"
                                @click="runPreset(preset)"
                            >
                                <Spinner
                                    v-if="running === preset.key"
                                    class="size-3.5"
                                />
                                <Play v-else class="size-3.5" />
                                Run
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
        </section>

        <!-- Output -->
        <section class="space-y-3">
            <h2
                class="text-xs font-medium tracking-wider text-zinc-500 uppercase"
            >
                Output
            </h2>

            <p
                v-if="!latest"
                class="rounded-lg border border-dashed border-zinc-800 p-6 text-center text-sm text-zinc-500"
            >
                Nothing has been run yet.
            </p>

            <div
                v-else
                class="overflow-hidden rounded-lg border border-zinc-800 bg-black"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-800 bg-zinc-900 px-4 py-2 text-xs"
                >
                    <code class="font-mono text-zinc-200">
                        <span class="text-emerald-400">$</span> php artisan
                        {{ latest.command }}
                    </code>
                    <span class="flex items-center gap-3 text-zinc-500">
                        <span
                            :class="
                                cn(
                                    'rounded px-1.5 py-0.5 font-mono',
                                    latest.exit_code === 0
                                        ? 'bg-emerald-500/15 text-emerald-300'
                                        : 'bg-red-500/15 text-red-300',
                                )
                            "
                        >
                            exit {{ latest.exit_code }}
                        </span>
                        {{ formatDuration(latest.duration_ms) }}
                        · {{ latest.user ?? 'deleted user' }} ·
                        {{ formatTime(latest.created_at) }}
                    </span>
                </div>
                <pre
                    class="max-h-[28rem] overflow-auto p-4 font-mono text-xs leading-relaxed whitespace-pre-wrap text-zinc-200"
                    >{{ latest.output }}</pre>
            </div>

            <div v-if="earlier.length" class="space-y-2 pt-2">
                <h3 class="text-sm font-medium text-zinc-300">Earlier runs</h3>
                <details
                    v-for="(run, i) in earlier"
                    :key="run.id ?? `unsaved-${i}`"
                    class="group rounded-lg border border-zinc-800 bg-zinc-900/60"
                >
                    <summary
                        class="flex cursor-pointer list-none items-center gap-3 px-3 py-2 text-xs"
                    >
                        <ChevronRight
                            class="size-3.5 shrink-0 text-zinc-500 transition-transform group-open:rotate-90"
                        />
                        <span
                            :class="
                                cn(
                                    'size-2 shrink-0 rounded-full',
                                    run.exit_code === 0
                                        ? 'bg-emerald-400'
                                        : 'bg-red-400',
                                )
                            "
                            :title="`exit ${run.exit_code}`"
                        />
                        <code
                            class="min-w-0 flex-1 truncate font-mono text-zinc-200"
                            >{{ run.command }}</code
                        >
                        <span class="hidden shrink-0 text-zinc-500 sm:inline">
                            {{ run.user ?? 'deleted user' }} ·
                            {{ formatTime(run.created_at) }}
                        </span>
                    </summary>
                    <pre
                        class="max-h-80 overflow-auto border-t border-zinc-800 bg-black p-3 font-mono text-xs leading-relaxed whitespace-pre-wrap text-zinc-300"
                        >{{ run.output }}</pre>
                </details>
            </div>
        </section>
    </div>
</template>
