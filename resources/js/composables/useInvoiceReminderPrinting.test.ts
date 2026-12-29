import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useInvoiceReminderPrinting } from './useInvoiceReminderPrinting';

const { error, reload } = vi.hoisted(() => ({ error: vi.fn(), reload: vi.fn() }));

vi.mock('@inertiajs/vue3', () => ({ router: { reload } }));
vi.mock('vue-sonner', () => ({ toast: { error, success: vi.fn() } }));

describe('useInvoiceReminderPrinting', () => {
    const request = vi.fn();

    beforeEach(() => {
        request.mockReset().mockResolvedValue(new Response(null, { status: 500 }));
        error.mockReset();
        vi.stubGlobal('fetch', request);
        vi.stubGlobal('route', (name: string) => `/${name}`);
    });

    afterEach(() => {
        document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT';
        vi.unstubAllGlobals();
    });

    it('sends the token refreshed by an Inertia login', async () => {
        const { printReminder } = useInvoiceReminderPrinting();

        document.cookie = 'XSRF-TOKEN=guest';
        await printReminder(1);
        document.cookie = `XSRF-TOKEN=${encodeURIComponent('member==')}`;
        await printReminder(1);

        const tokens = request.mock.calls.map(([, options]) => options.headers['X-XSRF-TOKEN']);

        expect(tokens).toEqual(['guest', 'member==']);
    });

    it('asks to reload the page when the token is missing', async () => {
        const { printReminder } = useInvoiceReminderPrinting();

        await expect(printReminder(1)).resolves.toBe(false);

        expect(request).not.toHaveBeenCalled();
        expect(error).toHaveBeenCalledWith('Jeton de sécurité introuvable. Rechargez la page.');
    });
});
