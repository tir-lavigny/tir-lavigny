import type { WebNavItem } from '@/types';
import { describe, expect, it, vi } from 'vitest';
import { isWebNavItemActive, resolveWebNavItems, webNavItems } from './useWebNavigation';

vi.mock('@inertiajs/vue3', () => ({
    usePage: vi.fn(),
}));

const allFeaturesOn = { guide: true };
const allFeaturesOff = { guide: false };

const shootingGroup: WebNavItem = {
    title: 'Tir',
    children: [
        { title: 'Initiation au tir', href: 'shooting-initiation' },
        { title: 'Tirs militaires', href: 'shootings' },
    ],
};

describe('resolveWebNavItems', () => {
    it('removes items whose feature flag is off', () => {
        const titles = resolveWebNavItems(webNavItems, allFeaturesOff).map((item) => item.title);

        expect(titles).not.toContain('Guide');
        expect(titles).toContain('Accueil');
    });

    it('keeps feature-gated items when the flag is on', () => {
        const titles = resolveWebNavItems(webNavItems, allFeaturesOn).map((item) => item.title);

        expect(titles).toContain('Guide');
    });

    it('drops a group whose children are all hidden', () => {
        const items: WebNavItem[] = [{ title: 'Group', children: [{ title: 'Guide', href: 'guide.show', feature: 'guide' }] }];

        expect(resolveWebNavItems(items, allFeaturesOff)).toEqual([]);
    });

    it('collapses a group with a single visible child into that child', () => {
        const items: WebNavItem[] = [
            {
                title: 'Group',
                children: [
                    { title: 'Guide', href: 'guide.show', feature: 'guide' },
                    { title: 'Initiation au tir', href: 'shooting-initiation' },
                ],
            },
        ];

        expect(resolveWebNavItems(items, allFeaturesOff)).toEqual([{ title: 'Initiation au tir', href: 'shooting-initiation' }]);
    });

    it('keeps a group with several visible children and filters its children', () => {
        const resolved = resolveWebNavItems([shootingGroup], allFeaturesOn);

        expect(resolved).toHaveLength(1);
        expect(resolved[0].children?.map((child) => child.title)).toEqual(['Initiation au tir', 'Tirs militaires']);
    });
});

describe('isWebNavItemActive', () => {
    it('matches a leaf by its route name', () => {
        const item: WebNavItem = { title: 'Tirs militaires', href: 'shootings' };

        expect(isWebNavItemActive(item, (name) => name === 'shootings')).toBe(true);
        expect(isWebNavItemActive(item, (name) => name === 'shootings.field')).toBe(false);
    });

    it('uses explicit match patterns when given', () => {
        const events: WebNavItem = { title: 'Événements', href: 'events', match: ['events', 'events.*'] };
        const onEventDetailPage = (pattern: string) => pattern === 'events.*';
        const onShootingsPage = (pattern: string) => pattern === 'shootings';

        expect(isWebNavItemActive(events, onEventDetailPage)).toBe(true);
        expect(isWebNavItemActive(events, onShootingsPage)).toBe(false);
    });

    it('marks a group active when any of its children is active', () => {
        expect(isWebNavItemActive(shootingGroup, (name) => name === 'shooting-initiation')).toBe(true);
        expect(isWebNavItemActive(shootingGroup, (name) => name === 'events')).toBe(false);
    });
});
