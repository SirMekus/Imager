import { formatUsd } from '@/lib/money';
import type { Generation } from '@/types/generations';

export function aspectStyle(size: string) {
    const [w, h] = size.split('x').map(Number);

    return { aspectRatio: `${w} / ${h}` };
}

export function formatWhen(iso: string) {
    return new Date(iso).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

export function estimateRange(g: Generation) {
    return g.estimated_cost_min === g.estimated_cost
        ? formatUsd(g.estimated_cost)
        : `${formatUsd(g.estimated_cost_min)} – ${formatUsd(g.estimated_cost)}`;
}

export function isInFlight(g: Generation) {
    return g.status === 'queued' || g.status === 'processing';
}
