import type {
    Brand,
    CurrentWorkspace,
    WorkspaceSummary,
} from '@/types/app';
import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            locale: string;
            locales: Record<string, string>;
            translations: Record<string, string>;
            notificationsUnread: number;
            dismissedBanners?: string[];
            brand: Brand;
            workspace: CurrentWorkspace | null;
            workspaces: WorkspaceSummary[];
            access: { admin: boolean; reseller: boolean };
            impersonating: { name: string } | null;
            registrationOpen: boolean;
            once: { generatedPassword?: string; mailTest?: { ok: boolean; message: string; mailer: string } };
            [key: string]: unknown;
        };
    }
}
