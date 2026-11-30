import type { AuthRoutes } from '@/lib/authRoutes';
import type { AuthArtPhoto } from '@/types/brand';
import type { Directive } from 'vue';
import type { Auth } from '@/types/auth';
import type { AdminSite } from '@/types/site';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            brand: { logo: string | null };
            authArt: AuthArtPhoto[];
            auth: Auth;
            sidebarOpen: boolean;
            adminSites: AdminSite[];
            currentSite: AdminSite | null;
            authRoutes: AuthRoutes;
            [key: string]: unknown;
        };
    }
}

declare module 'vue' {
    interface GlobalDirectives {
        vFocus: Directive<HTMLElement, boolean | undefined>;
    }

    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}
