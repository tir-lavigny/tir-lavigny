<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

import { toAsciiSlug } from '@/lib/headings';
import { safeUrl } from '@/lib/safe-url';

defineOptions({
    inheritAttrs: false,
});

const props = defineProps<{
    href?: string;
}>();

const isInternal = computed(() => {
    const href = props.href ?? '';

    return (href.startsWith('/') && !href.startsWith('//')) || href.startsWith('./') || href.startsWith('../');
});

const resolvedHref = computed(() => {
    const href = props.href ?? '';

    if (href === '') {
        return href;
    }

    if (href.includes('#')) {
        return href.replace(/#(.*)$/, (_match, hash: string) => {
            let decoded = hash;

            try {
                decoded = decodeURIComponent(hash);
            } catch {
                // Keep the raw hash when it is not valid percent-encoded text.
            }

            return `#${toAsciiSlug(decoded)}`;
        });
    }

    if (href.startsWith('/guide') || href.startsWith('./') || href.startsWith('../')) {
        return `${href}#guide-content`;
    }

    return href;
});

const safeHref = computed(() => safeUrl(resolvedHref.value));
</script>

<template>
    <Link v-if="isInternal && safeHref" v-bind="$attrs" :href="safeHref">
        <slot />
    </Link>

    <a v-else v-bind="$attrs" :href="safeHref">
        <slot />
    </a>
</template>
