<script setup lang="ts">
import { computed } from 'vue';

import ResponsiveImage from '@/components/ResponsiveImage.vue';
import { safeUrl } from '@/lib/safe-url';

const props = defineProps<{
    src?: string;
    alt?: string;
}>();

const safeSrc = computed(() => safeUrl(props.src, { allowDataImage: true }));
</script>

<template>
    <figure class="not-prose my-8">
        <ResponsiveImage
            v-if="safeSrc"
            :src="safeSrc"
            :alt="alt ?? ''"
            sizes="(min-width: 1024px) 768px, 100vw"
            loading="lazy"
            decoding="async"
            class="border-border mx-auto max-h-[70vh] w-auto max-w-full rounded-lg border"
        />

        <figcaption v-if="$slots.caption" class="text-muted-foreground mt-2 text-sm">
            <slot name="caption" />
        </figcaption>
    </figure>
</template>
