/** Amounts are integer nano units of `currency`; show `formatted` instead. */
export type CreditSummary = {
    balance: number;
    /** Held for generations that are submitted or running. */
    reserved: number;
    /** balance - reserved: what new generations may use. */
    available: number;
    currency: string;
    formatted: { balance: string; reserved: string; available: string };
};

export type CreditTransaction = {
    id: number;
    type: 'purchase' | 'charge';
    amount: number;
    balance_after: number;
    formatted: { amount: string; balance_after: string };
    currency: string;
    description: string | null;
    generation: { reference: string; prompt: string } | null;
    created_at: string;
};

export type ReportLine = {
    generations: number;
    charged: number;
    provider_cost: number;
    profit: number;
    formatted: { charged: string; provider_cost: string; profit: string };
};

export type ReconciliationDay = {
    date: string;
    recorded_generations: number;
    recorded_cost: number;
    reported_generations: number;
    reported_cost: number;
    difference: number;
    formatted: {
        recorded_cost: string;
        reported_cost: string;
        difference: string;
    };
};

export type Reconciliation = {
    provider: string;
    available: boolean;
    error: string | null;
    days: ReconciliationDay[];
    totals: Omit<ReconciliationDay, 'date'> | null;
};

export type AdminReport = {
    from: string;
    to: string;
    currency: string;
    totals: ReportLine & {
        purchased: number;
        formatted: { purchased: string };
    };
    daily: (ReportLine & { date: string })[];
    users: (ReportLine & { id: number; name: string; email: string })[];
    reconciliation: Reconciliation[];
};
