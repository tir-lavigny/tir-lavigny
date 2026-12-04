<script setup lang="ts">
import { computed } from 'vue';
import { Search } from '@lucide/vue';

import { Button } from '@/components/ui/button';
import { useGuideSearch } from '@/composables/useGuideSearch';

const { openSearch } = useGuideSearch();

const shortcut = computed(() => {
    if (typeof navigator === 'undefined') {
        return 'Ctrl + K';
    }

    return /mac|iphone|ipad/i.test(navigator.platform) ? '⌘ + K' : 'Ctrl + K';
});
</script>

<template>
    <Button variant="outline" class="text-muted-foreground w-full justify-between font-normal" @click="openSearch">
        <span class="flex items-center gap-2">
            <Search class="size-4" />
            Rechercher…
        </span>

        <kbd class="bg-muted text-muted-foreground rounded border px-1.5 py-0.5 text-[10px] font-medium">{{ shortcut }}</kbd>
    </Button>
</template>
