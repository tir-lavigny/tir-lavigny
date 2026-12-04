<script setup lang="ts">
import { computed } from 'vue';
import { FileText } from '@lucide/vue';

import GuideSearchHighlight from '@/components/guide/GuideSearchHighlight.vue';
import { Muted } from '@/components/typography/texts';
import { CommandGroup, CommandItem, CommandList } from '@/components/ui/command';
import { getDocuments, type GuideDocument } from '@/contents/newcomers/index';
import { searchGuide } from '@/lib/guide-search';

const props = defineProps<{
    query: string;
}>();

const emit = defineEmits<{
    select: [document: GuideDocument];
}>();

const documents = getDocuments();
const results = computed(() => searchGuide(documents, props.query));
</script>

<template>
    <CommandList class="max-h-[60vh]">
        <CommandGroup v-if="results.length" heading="Pages du guide">
            <CommandItem
                v-for="result in results"
                :key="result.document.slug"
                :value="result.document.slug"
                class="cursor-pointer items-start"
                @select="emit('select', result.document)"
            >
                <FileText class="text-muted-foreground mt-0.5 size-4" />

                <span class="flex min-w-0 flex-col">
                    <span class="truncate">
                        <GuideSearchHighlight :segments="result.title" />
                    </span>

                    <span v-if="result.snippet" class="text-muted-foreground line-clamp-2 text-xs">
                        <GuideSearchHighlight :segments="result.snippet" />
                    </span>

                    <span v-else-if="result.document.description" class="text-muted-foreground truncate text-xs">
                        <GuideSearchHighlight :segments="result.description" />
                    </span>

                    <span v-else class="text-muted-foreground truncate text-xs">
                        {{ result.document.slug }}
                    </span>
                </span>
            </CommandItem>
        </CommandGroup>

        <Muted v-else-if="query.trim() !== ''" class="py-6 text-center"> Aucun résultat pour cette recherche. </Muted>
    </CommandList>
</template>
