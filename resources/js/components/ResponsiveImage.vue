<script setup lang="ts">
import manifest from '@/lib/responsive-images.json';
import { computed } from 'vue';

interface ResponsiveImageVariant {
    path: string;
    width: number;
    height: number;
}

interface ResponsiveImageEntry {
    width: number;
    height: number;
    source_url: string;
    variants: ResponsiveImageVariant[];
}

interface Props {
    src: string;
    alt?: string;
    sizes?: string;
    loading?: 'lazy' | 'eager';
    decoding?: 'async' | 'sync' | 'auto';
    fetchpriority?: 'high' | 'low' | 'auto';
    width?: number;
    height?: number;
}

const props = withDefaults(defineProps<Props>(), {
    alt: '',
    sizes: '100vw',
    loading: 'lazy',
    decoding: 'async',
    fetchpriority: 'auto',
});

defineOptions({
    inheritAttrs: false,
});

const images = (manifest as { images: Record<string, ResponsiveImageEntry> }).images;
const entry = computed(() => images[props.src]);
const source = computed(() => entry.value?.source_url ?? props.src);
const srcset = computed(() => entry.value?.variants.map((variant) => `${variant.path} ${variant.width}w`).join(', '));
const width = computed(() => props.width ?? entry.value?.width);
const height = computed(() => props.height ?? entry.value?.height);
</script>

<template>
    <img
        :src="source"
        :srcset="srcset || undefined"
        :sizes="srcset ? sizes : undefined"
        :alt="alt"
        :width="width"
        :height="height"
        :loading="loading"
        :decoding="decoding"
        :fetchpriority="fetchpriority"
        v-bind="$attrs"
    />
</template>
