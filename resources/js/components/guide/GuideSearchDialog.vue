<script setup lang="ts">
import { useEventListener } from '@vueuse/core';
import { router } from '@inertiajs/vue3';

import { Command, CommandInput } from '@/components/ui/command';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import GuideSearchResults from '@/components/guide/GuideSearchResults.vue';
import { useGuideSearch } from '@/composables/useGuideSearch';
import type { GuideDocument } from '@/contents/newcomers/index';

const { open } = useGuideSearch();

useEventListener(window, 'keydown', (event) => {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        open.value = !open.value;
    }
});

function visit(document: GuideDocument): void {
    const url = document.slug === '' ? route('guide.show') : route('guide.show', { path: document.slug });

    open.value = false;
    router.visit(`${url}#guide-content`);
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="overflow-hidden p-0 shadow-lg">
            <DialogTitle class="sr-only">Rechercher dans le guide</DialogTitle>

            <Command
                v-slot="{ search }"
                :should-filter="false"
                class="[&_[cmdk-group-heading]]:text-muted-foreground [&_[cmdk-group-heading]]:px-2 [&_[cmdk-group-heading]]:font-medium [&_[cmdk-group]]:px-2 [&_[cmdk-group]:not([hidden])_~[cmdk-group]]:pt-0 [&_[cmdk-input-wrapper]_svg]:h-5 [&_[cmdk-input-wrapper]_svg]:w-5 [&_[cmdk-input]]:h-12 [&_[cmdk-item]]:px-2 [&_[cmdk-item]]:py-3 [&_[cmdk-item]_svg]:h-5 [&_[cmdk-item]_svg]:w-5"
            >
                <CommandInput placeholder="Rechercher dans le guide…" />
                <GuideSearchResults :query="search" @select="visit" />
            </Command>
        </DialogContent>
    </Dialog>
</template>
