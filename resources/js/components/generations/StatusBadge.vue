<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { GenerationStatus } from '@/types/generations';

defineProps<{ status: GenerationStatus; canRetry?: boolean }>();

const styles: Record<GenerationStatus, string> = {
    pending:
        'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
    queued: 'bg-muted text-muted-foreground',
    processing: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300',
    succeeded:
        'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    failed: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
};
</script>

<template>
    <Badge :class="cn('capitalize', styles[status])" data-test="status">
        {{ status === 'pending' ? 'Not submitted' : status }}
    </Badge>
</template>
