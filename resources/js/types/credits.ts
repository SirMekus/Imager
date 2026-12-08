/** Amounts are integer nano units of `currency`. */
export type CreditSummary = {
    balance: number;
    /** Held for generations that are submitted or running. */
    reserved: number;
    /** balance - reserved: what new generations may use. */
    available: number;
    currency: string;
};

export type CreditTransaction = {
    id: number;
    type: 'purchase' | 'charge';
    amount: number;
    balance_after: number;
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
};

export type ReconciliationDay = {
    date: string;
    recorded_generations: number;
    recorded_cost: number;
    reported_generations: number;
    reported_cost: number;
    difference: number;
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
    totals: ReportLine & { purchased: number };
    daily: (ReportLine & { date: string })[];
    users: (ReportLine & { id: number; name: string; email: string })[];
    reconciliation: Reconciliation[];
};
