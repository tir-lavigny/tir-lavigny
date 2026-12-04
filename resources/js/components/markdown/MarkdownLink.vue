<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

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

    if (href === '' || href.includes('#')) {
        return href;
    }

    if (href.startsWith('/guide') || href.startsWith('./') || href.startsWith('../')) {
        return `${href}#guide-content`;
    }

    return href;
});
</script>

<template>
    <Link v-if="isInternal && href" v-bind="$attrs" :href="resolvedHref">
        <slot />
    </Link>

    <a v-else v-bind="$attrs" :href="href">
        <slot />
    </a>
</template>
