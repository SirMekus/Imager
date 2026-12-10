export type ConsolePreset = {
    key: string;
    group: string;
    label: string;
    description: string;
    command: string;
    confirm: boolean;
};

export type ConsoleRun = {
    id: number;
    command: string;
    exit_code: number;
    output: string;
    duration_ms: number;
    user: string | null;
    created_at: string;
};
