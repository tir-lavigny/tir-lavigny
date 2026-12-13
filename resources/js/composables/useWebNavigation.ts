import type { SharedData, WebNavItem } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { BookOpen, Calendar, Crosshair, House, Target, UserPlus, Users } from '@lucide/vue';
import { computed } from 'vue';

export const webNavItems: WebNavItem[] = [
    {
        title: 'Accueil',
        href: 'home',
        icon: House,
    },
    {
        title: 'Tir',
        icon: Target,
        children: [
            {
                title: 'Initiation au tir',
                href: 'shooting-initiation',
                icon: Crosshair,
            },
            {
                title: 'Tirs militaires',
                href: 'shootings',
                icon: Target,
            },
            {
                title: 'Tir fédéral en campagne',
                href: 'shootings.field',
                icon: Target,
            },
        ],
    },
    {
        title: 'Événements',
        href: 'events',
        icon: Calendar,
        match: ['events', 'events.*'],
    },
    {
        title: 'Le club',
        icon: Users,
        children: [
            {
                title: 'Comité',
                href: 'committee',
                icon: Users,
            },
            {
                title: "Membres d'honneur",
                href: 'honorary-members',
                icon: Users,
            },
        ],
    },
    {
        title: 'Guide',
        href: 'guide.show',
        icon: BookOpen,
        feature: 'guide',
    },
    {
        title: 'Devenir membre',
        href: 'become-member',
        icon: UserPlus,
        cta: true,
    },
];

/**
 * Drops items whose feature is off, drops groups left without visible children,
 * and turns a group with a single visible child into that child's plain link.
 */
export function resolveWebNavItems(items: WebNavItem[], features: Record<string, boolean>): WebNavItem[] {
    return items.flatMap((item) => {
        if (item.feature && !features[item.feature]) {
            return [];
        }

        if (!item.children) {
            return [item];
        }

        const visibleChildren = resolveWebNavItems(item.children, features);

        if (visibleChildren.length === 0) {
            return [];
        }

        if (visibleChildren.length === 1) {
            return visibleChildren;
        }

        return [{ ...item, children: visibleChildren }];
    });
}

/**
 * A group is active when any of its children is active.
 */
export function isWebNavItemActive(item: WebNavItem, isRouteCurrent: (routeName: string) => boolean): boolean {
    if (item.children) {
        return item.children.some((child) => isWebNavItemActive(child, isRouteCurrent));
    }

    const patterns = item.match ?? (item.href ? [item.href] : []);

    return patterns.some((pattern) => isRouteCurrent(pattern));
}

export function useWebNavigation() {
    const page = usePage<SharedData>();

    const visibleItems = computed(() => resolveWebNavItems(webNavItems, page.props.features));
    const primaryItems = computed(() => visibleItems.value.filter((item) => !item.cta));
    const ctaItems = computed(() => visibleItems.value.filter((item) => item.cta));

    const isItemActive = (item: WebNavItem): boolean => isWebNavItemActive(item, (routeName) => route().current(routeName));

    return { primaryItems, ctaItems, isItemActive };
}
