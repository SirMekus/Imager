export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    role?: 'regular' | 'admin';
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    can: {
        viewAdminReport: boolean;
        runConsoleCommands: boolean;
        viewAllGenerations: boolean;
    };
};
