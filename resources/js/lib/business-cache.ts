import { router } from '@inertiajs/react';

type BusinessProps = { auth?: { business?: { id: number } | null } };

/**
 * Sidebar links prefetch their pages and Inertia keeps those responses for a
 * while. After switching business, a cached invoices (or clients, expenses...)
 * page would still show the previous business, so drop every cached page as
 * soon as a response arrives for a different business than the last one.
 */
export function flushCacheOnBusinessChange() {
    let currentBusinessId: number | null | undefined;

    router.on('navigate', (event) => {
        const businessId = (event.detail.page.props as BusinessProps).auth?.business?.id ?? null;

        if (currentBusinessId !== undefined && businessId !== currentBusinessId) {
            router.flushAll();
        }

        currentBusinessId = businessId;
    });
}
