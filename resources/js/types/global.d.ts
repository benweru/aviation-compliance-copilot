import type { SharedUser } from '@/types/avco';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: { user: SharedUser | null };
            sidebarOpen: boolean;
            ai: { online: boolean; label: string };
            flash: { success?: string | null; error?: string | null };
            [key: string]: unknown;
        };
    }
}
