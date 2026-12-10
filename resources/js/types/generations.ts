export type GenerationStatus =
    | 'pending'
    | 'queued'
    | 'processing'
    | 'succeeded'
    | 'failed';

/** User-facing price range from the server, in nano units of `currency` (markup included). */
export type Estimate = {
    min: number;
    max: number;
    currency: string;
    lines: { label: string; detail: string; min: number; max: number }[];
};

/** Money fields are integer nano units (1/1e9) of `currency`. */
export type Generation = {
    id: number;
    reference: string;
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
    provider: string;
    status: GenerationStatus;
    can_retry: boolean;
    currency: string;
    estimated_cost_min: number;
    estimated_cost: number;
    actual_cost: number | null;
    image_url: string | null;
    image_stored: boolean;
    image_expired: boolean;
    error: string | null;
    created_at: string;
    completed_at: string | null;
};

/** A Laravel paginated resource collection. */
export type Paginated<T> = {
    data: T[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
};

export type MoneyTotal = { currency: string; amount: number };

/** A generation as admins see it: who made it, and what it cost us. */
export type AdminGeneration = Generation & {
    user: { id: number; name: string; email: string } | null;
    /** What the provider charged us, in nano units of `currency`. */
    provider_cost: number | null;
    /** actual_cost − provider_cost, when both are known. */
    profit: number | null;
    /** The provider's own id for the generation. */
    provider_reference: string | null;
    /** Token counts reported by the provider. */
    usage: Record<string, number>;
    error_code: string | null;
    started_at: string | null;
    last_synced_at: string | null;
};
