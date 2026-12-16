import { downloadUrl } from '@/lib/export';
import { DOMWrapper, flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { TooltipProvider } from 'reka-ui';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { h } from 'vue';
import EventExportDialog from './EventExportDialog.vue';

vi.mock('@/lib/export', async (importOriginal) => ({ ...(await importOriginal<typeof import('@/lib/export')>()), downloadUrl: vi.fn() }));

const STORAGE_KEY = 'event-export-colors';
const body = new DOMWrapper(document.body);
let wrapper: VueWrapper;

const openDialog = async () => {
    // The app layout provides the tooltip context around every back-office page.
    wrapper = mount(TooltipProvider, {
        attachTo: document.body,
        slots: {
            default: () =>
                h(EventExportDialog, {
                    open: true,
                    columns: { title: 'Titre', date: 'Date', location: 'Lieu' },
                    columnDescriptions: { title: "Nom de l'événement", date: 'Date de début', location: 'Nom du lieu' },
                    defaultColumns: ['date', 'title'],
                    colorPresets: [{ match: 'Tir fédéral', color: '#BDD7EE' }],
                }),
        },
    });
    await vi.advanceTimersByTimeAsync(300);
    await flushPromises();
};

const clickButton = (text: string) =>
    body
        .findAll('button')
        .find((button) => button.text() === text)!
        .trigger('click');

const exportedParams = async (): Promise<URLSearchParams> => {
    await clickButton('Exporter');

    return new URLSearchParams(vi.mocked(downloadUrl).mock.lastCall![0].split('?')[1]);
};

describe('EventExportDialog', () => {
    beforeEach(() => {
        vi.useFakeTimers({ now: new Date('2026-06-15T12:00:00') });
        localStorage.clear();
        vi.mocked(downloadUrl).mockClear();
        vi.stubGlobal(
            'ResizeObserver',
            class {
                observe() {}
                unobserve() {}
                disconnect() {}
            },
        );
        vi.stubGlobal('route', (name: string) => `/${name}`);
        vi.stubGlobal(
            'fetch',
            vi.fn(async () =>
                Response.json({
                    count: 3,
                    titles: [
                        { title: 'TIR FEDERAL en campagne', count: 2 },
                        { title: 'Assemblée', count: 1 },
                    ],
                }),
            ),
        );
    });

    afterEach(() => {
        wrapper.unmount();
        vi.unstubAllGlobals();
        vi.useRealTimers();
    });

    it('exports the current year with the default columns and colours', async () => {
        await openDialog();
        expect(body.text()).toContain('3 événements à exporter.');

        const params = await exportedParams();

        expect(params.get('year')).toBe('2026');
        expect(params.has('from')).toBe(false);
        expect(params.getAll('columns[]')).toEqual(['date', 'title']);
        expect(params.get('color_rules[0][match]')).toBe('Tir fédéral');
    });

    it('lets the title be moved to the first column', async () => {
        await openDialog();

        await body.find('[aria-label="Monter la colonne Titre"]').trigger('click');

        expect((await exportedParams()).getAll('columns[]')).toEqual(['title', 'date']);
    });

    it('explains a column when hovering its name', async () => {
        await openDialog();

        await body
            .findAll('label span')
            .find((label) => label.text() === 'Lieu')!
            .trigger('pointermove');
        await vi.advanceTimersByTimeAsync(1000);

        expect(body.find('[role="tooltip"]').text()).toContain('Nom du lieu');
    });

    it('exports a custom period', async () => {
        await openDialog();

        await body.findAll('[role="tab"]')[1].trigger('mousedown', { button: 0 });
        await body.find('#export-from').setValue('2026-03-12');
        await body.find('#export-to').setValue('2026-12-31');

        const params = await exportedParams();

        expect(params.has('year')).toBe(false);
        expect(params.get('from')).toBe('2026-03-12');
        expect(params.get('to')).toBe('2026-12-31');
    });

    it('adds a colour from an uncoloured title and remembers it', async () => {
        await openDialog();
        expect(body.text()).not.toContain('TIR FEDERAL en campagne (2)');

        await clickButton('Assemblée (1)');

        expect((await exportedParams()).get('color_rules[1][match]')).toBe('Assemblée');
        expect(JSON.parse(localStorage.getItem(STORAGE_KEY)!).rules).toHaveLength(2);
    });

    it('restores saved colours and can reset them to the presets', async () => {
        localStorage.setItem(STORAGE_KEY, JSON.stringify({ enabled: true, rules: [{ match: 'Match', color: '#123456' }] }));
        await openDialog();
        expect((body.find('[aria-label="Titre 1"]').element as HTMLInputElement).value).toBe('Match');

        await clickButton('Réinitialiser');

        expect((body.find('[aria-label="Titre 1"]').element as HTMLInputElement).value).toBe('Tir fédéral');
    });

    it('falls back to the presets when the saved colours are unreadable', async () => {
        localStorage.setItem(STORAGE_KEY, '{broken');
        await openDialog();

        expect((body.find('[aria-label="Titre 1"]').element as HTMLInputElement).value).toBe('Tir fédéral');
    });
});
