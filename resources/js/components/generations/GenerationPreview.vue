<script setup lang="ts">
import { CircleAlert, Clock, ImageOff, Loader, RotateCcw } from '@lucide/vue';
import { ref, watch } from 'vue';
import { aspectStyle } from '@/lib/generations';
import type { Generation } from '@/types/generations';

const props = defineProps<{ generation: Generation; linkImage?: boolean }>();

// Provider image links expire; show a placeholder once they stop loading.
const broken = ref(false);
watch(
    () => props.generation.image_url,
    () => (broken.value = false),
);
</script>

<template>
    <div
        class="relative flex items-center justify-center overflow-hidden bg-muted"
        :style="aspectStyle(generation.size)"
    >
        <template
            v-if="
                generation.status === 'succeeded' &&
                generation.image_url &&
                !broken
            "
        >
            <a
                v-if="linkImage"
                :href="generation.image_url"
                target="_blank"
                rel="noopener"
                class="block size-full"
            >
                <img
                    :src="generation.image_url"
                    :alt="generation.prompt"
                    class="size-full object-contain"
                    @error="broken = true"
                />
            </a>
            <img
                v-else
                :src="generation.image_url"
                :alt="generation.prompt"
                loading="lazy"
                class="size-full object-cover"
                @error="broken = true"
            />
        </template>
        <div
            v-else
            class="flex flex-col items-center gap-2 p-4 text-center text-sm text-muted-foreground"
        >
            <template v-if="generation.status === 'succeeded'">
                <ImageOff class="size-6" />
                Image link expired
            </template>
            <template v-else-if="generation.status === 'failed'">
                <CircleAlert class="size-6 text-destructive" />
                {{ generation.error ?? 'Generation failed' }}
            </template>
            <template v-else-if="generation.status === 'pending'">
                <RotateCcw class="size-6 text-amber-600" />
                {{ generation.error ?? 'Not submitted yet' }}
            </template>
            <template v-else-if="generation.status === 'processing'">
                <Loader class="size-6 animate-spin" />
                Generating…
            </template>
            <template v-else>
                <Clock class="size-6 animate-pulse" />
                Waiting in queue…
            </template>
        </div>
    </div>
</template>
