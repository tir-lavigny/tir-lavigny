<script setup lang="ts">
import ResponsiveImage from '@/components/ResponsiveImage.vue';

defineOptions({
    inheritAttrs: false,
});
</script>

<template>
    <ResponsiveImage
        src="/images/logo.webp"
        alt=""
        :width="256"
        :height="324"
        loading="eager"
        decoding="async"
        class="object-contain"
        v-bind="$attrs"
    />
</template>
