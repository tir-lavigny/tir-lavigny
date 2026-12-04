<script setup lang="ts">
import type { SearchSegment } from '@/lib/guide-search';

defineProps<{
    segments: SearchSegment[];
}>();
</script>

<template>
    <span>
        <template v-for="(segment, index) in segments" :key="index">
            <mark v-if="segment.match" class="bg-primary/15 text-foreground rounded-sm px-0.5">{{ segment.text }}</mark>
            <template v-else>{{ segment.text }}</template>
        </template>
    </span>
</template>
