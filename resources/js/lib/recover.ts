/**
 * Safety nets against a blank screen.
 *
 * A blank page with no title means React crashed while showing the page, or
 * a script from an older build could not be loaded. A manual refresh always
 * fixed it, so do that refresh automatically, but only once in a short
 * window so a page that really is broken can't reload forever.
 */
const RELOAD_KEY = 'estymate:recovery-reload';
const RELOAD_WINDOW_MS = 10_000;

function reloadOnce(): boolean {
    try {
        const last = Number(window.sessionStorage.getItem(RELOAD_KEY) ?? 0);
        if (Date.now() - last < RELOAD_WINDOW_MS) {
            return false;
        }
        window.sessionStorage.setItem(RELOAD_KEY, String(Date.now()));
    } catch {
        // Storage can be blocked (private mode); still worth one reload.
    }

    window.location.reload();

    return true;
}

export function recoverFromFailedLoad(error: unknown) {
    console.error(error);
    reloadOnce();
}

export function reloadOnStaleAssets() {
    if (typeof window === 'undefined') {
        return;
    }

    // Vite fires this when a page's code from an older deploy is missing.
    window.addEventListener('vite:preloadError', (event) => {
        if (reloadOnce()) {
            event.preventDefault();
        }
    });
}
