export type ConsolePreset = {
    key: string;
    group: string;
    label: string;
    description: string;
    command: string;
    confirm: boolean;
};

export type ConsoleRun = {
    /** null when the run couldn't be recorded (no table yet). */
    id: number | null;
    command: string;
    exit_code: number;
    output: string;
    duration_ms: number;
    user: string | null;
    created_at: string;
};
