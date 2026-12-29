import { onBeforeUnmount, ref, type Ref } from 'vue';

const PREVIEW_DELAY = 300;

/**
 * Totals of a document calculated by the server while its lines are typed. They are null as long as
 * the lines cannot be calculated, so that outdated amounts never stay on screen.
 */
export function useTotalsPreview<Totals>(url: () => string, items: () => unknown[]) {
    const totals = ref(null) as Ref<Totals | null>;
    let timer: ReturnType<typeof setTimeout> | undefined;
    let latestRequest = 0;

    const requestTotals = async (): Promise<Totals | null> => {
        const xsrfToken = document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1];

        try {
            const response = await fetch(url(), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    ...(xsrfToken ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrfToken) } : {}),
                },
                body: JSON.stringify({ items: items() }),
            });

            return response.ok ? ((await response.json()) as Totals) : null;
        } catch {
            return null;
        }
    };

    const fetchPreview = async (): Promise<void> => {
        const request = ++latestRequest;
        const result = items().length === 0 ? null : await requestTotals();

        if (request === latestRequest) {
            totals.value = result;
        }
    };

    const schedulePreview = (): void => {
        clearTimeout(timer);
        timer = setTimeout(fetchPreview, PREVIEW_DELAY);
    };

    onBeforeUnmount(() => clearTimeout(timer));

    return { totals, fetchPreview, schedulePreview };
}
