import * as Sentry from '@sentry/browser';

type Integrations = NonNullable<
    Parameters<typeof Sentry.init>[0]
>['integrations'];

function meta(name: string): string {
    return document.querySelector<HTMLMetaElement>(`meta[name="${name}"]`)
        ?.content ?? '';
}

export function initSentry(integrations: Integrations = []): void {
    const dsn = meta('sentry-dsn');
    const userId = meta('user-id');

    // When no real DSN is configured, route to the local Spotlight sidecar so
    // nothing reaches Sentry. A syntactically valid DSN is still required for the
    // SDK to initialise; the tunnel option redirects all transport to Spotlight.
    const useSpotlight = !dsn;
    const effectiveDsn = dsn || 'https://0@o0.ingest.sentry.io/0';

    Sentry.init({
        dsn: effectiveDsn,
        // Sentry 11 collects more by default, this keeps it close to v10.
        dataCollection: { userInfo: false, cookies: false, httpBodies: [] },
        // Same values as the PHP SDK reads from its env. Without them the browser
        // reports no release, and "production" on acceptance too.
        release: meta('sentry-release') || undefined,
        environment: meta('sentry-environment') || undefined,
        tunnel: useSpotlight ? 'http://localhost:8969/stream' : undefined,
        integrations,
        // Turbo aborts in-flight fetch() visits on navigation; Firefox reports
        // that as this TypeError instead of an AbortError. Not an app bug.
        ignoreErrors: ['NetworkError when attempting to fetch resource.'],
    });

    // Only the id, never the email address. The feedback form prefills the email itself, see molshoop.ts.
    if (userId) {
        Sentry.setUser({ id: userId });
    }
}
