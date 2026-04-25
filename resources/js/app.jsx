import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { ClerkProvider } from '@clerk/clerk-react';
import axios from 'axios';

const PUBLISHABLE_KEY = import.meta.env.VITE_CLERK_PUBLISHABLE_KEY || 'pk_test_placeholder';

// Global Axios interceptor for any direct axios calls
axios.interceptors.request.use(async (config) => {
    if (window.Clerk && window.Clerk.session) {
        try {
            const token = await window.Clerk.session.getToken();
            if (token) {
                config.headers.Authorization = `Bearer ${token}`;
            }
        } catch (e) {
            console.error("Failed to fetch Clerk token via Axios", e);
        }
    }
    return config;
});

// Inertia specific header injection
router.on('before', async (event) => {
    if (window.Clerk && window.Clerk.session) {
        try {
            const token = await window.Clerk.session.getToken();
            if (token) {
                event.detail.visit.headers['Authorization'] = `Bearer ${token}`;
            }
        } catch (e) {
            console.error("Failed to fetch Clerk token via Inertia", e);
        }
    }
});

createInertiaApp({
    resolve: (name) => resolvePageComponent(`./Pages/${name}.jsx`, import.meta.glob('./Pages/**/*.jsx')),
    setup({ el, App, props }) {
        createRoot(el).render(
            <ClerkProvider publishableKey={PUBLISHABLE_KEY}>
                <App {...props} />
            </ClerkProvider>
        );
    },
});
