import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { defineComponent } from 'vue';
import { useTotalsPreview } from './useTotalsPreview';

const response = (ok: boolean, body: unknown = {}): Response => ({ ok, json: async () => body }) as Response;

const setup = (items: unknown[] = [{ type: 'fee' }]) => {
    let preview!: ReturnType<typeof useTotalsPreview<{ total: string }>>;
    mount(
        defineComponent({
            setup() {
                preview = useTotalsPreview<{ total: string }>(
                    () => '/preview',
                    () => items,
                );
                return () => null;
            },
        }),
    );
    return preview;
};

describe('useTotalsPreview', () => {
    afterEach(() => vi.unstubAllGlobals());

    it('clears the totals when the lines are refused', async () => {
        const fetchMock = vi
            .fn()
            .mockResolvedValueOnce(response(true, { total: '150.00' }))
            .mockResolvedValueOnce(response(false));
        vi.stubGlobal('fetch', fetchMock);
        const { totals, fetchPreview } = setup();

        await fetchPreview();
        expect(totals.value).toEqual({ total: '150.00' });

        await fetchPreview();
        expect(totals.value).toBeNull();
    });

    it('clears the totals when the server cannot be reached', async () => {
        const fetchMock = vi
            .fn()
            .mockResolvedValueOnce(response(true, { total: '150.00' }))
            .mockRejectedValueOnce(new TypeError('Failed to fetch'));
        vi.stubGlobal('fetch', fetchMock);
        const { totals, fetchPreview } = setup();

        await fetchPreview();
        await fetchPreview();

        expect(totals.value).toBeNull();
    });

    it('ignores an answer that arrives after a more recent one', async () => {
        let answerFirst!: (value: Response) => void;
        const fetchMock = vi
            .fn()
            .mockReturnValueOnce(new Promise<Response>((resolve) => (answerFirst = resolve)))
            .mockResolvedValueOnce(response(true, { total: '120.00' }));
        vi.stubGlobal('fetch', fetchMock);
        const { totals, fetchPreview } = setup();

        const first = fetchPreview();
        await fetchPreview();
        answerFirst(response(true, { total: '150.00' }));
        await first;

        expect(totals.value).toEqual({ total: '120.00' });
    });
});
