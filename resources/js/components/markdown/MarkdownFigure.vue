<script setup lang="ts">
defineProps<{
    src?: string;
    alt?: string;
}>();
</script>

<template>
    <figure class="not-prose my-8">
        <img v-if="src" :src="src" :alt="alt ?? ''" loading="lazy" decoding="async" class="border-border w-full rounded-lg border object-cover" />

        <figcaption v-if="$slots.caption" class="text-muted-foreground mt-2 text-sm">
            <slot name="caption" />
        </figcaption>
    </figure>
</template>
