<script setup lang="ts">
import { computed } from 'vue';
import { ArrowRight, BookOpen, ChevronRight, ExternalLink, ShieldCheck } from '@lucide/vue';

import { Button, type ButtonVariants } from '@/components/ui/button';
import { safeUrl } from '@/lib/safe-url';
import { Link } from '@inertiajs/vue3';

const icons = {
    'arrow-right': ArrowRight,
    'book-open': BookOpen,
    'chevron-right': ChevronRight,
    'external-link': ExternalLink,
    'shield-check': ShieldCheck,
} as const;

type IconName = keyof typeof icons;

const props = withDefaults(
    defineProps<{
        href?: string;
        variant?: ButtonVariants['variant'];
        size?: ButtonVariants['size'];
        icon?: IconName;
    }>(),
    {
        variant: 'default',
        size: 'default',
    },
);

const icon = computed(() => (props.icon ? icons[props.icon] : null));
const isExternal = computed(() => /^https?:\/\//.test(props.href ?? ''));
const resolvedHref = computed(() => {
    const href = props.href ?? '';

    if (href === '' || href.includes('#')) {
        return href;
    }

    if (href.startsWith('/guide') || href.startsWith('./') || href.startsWith('../')) {
        return `${href}#guide-content`;
    }

    return href;
});

const safeHref = computed(() => safeUrl(resolvedHref.value));
</script>

<template>
    <span class="not-prose inline-flex">
        <Button v-if="safeHref && !isExternal" as-child :variant="variant" :size="size">
            <Link :href="safeHref">
                <component :is="icon" v-if="icon" />
                <slot />
            </Link>
        </Button>

        <Button v-else-if="safeHref" as-child :variant="variant" :size="size">
            <a :href="safeHref" target="_blank" rel="noopener noreferrer">
                <component :is="icon" v-if="icon" />
                <slot />
            </a>
        </Button>

        <Button v-else :variant="variant" :size="size">
            <component :is="icon" v-if="icon" />
            <slot />
        </Button>
    </span>
</template>
