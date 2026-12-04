<script setup lang="ts">
import { computed } from 'vue';
import { FileText } from '@lucide/vue';

import { Muted } from '@/components/typography/texts';
import { CommandGroup, CommandItem, CommandList } from '@/components/ui/command';
import { getDocuments, type GuideDocument } from '@/contents/newcomers/index';
import { searchableText, searchGuide } from '@/lib/guide-search';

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
                v-for="document in results"
                :key="document.slug"
                :value="document.slug"
                class="cursor-pointer"
                @select="emit('select', document)"
            >
                <FileText class="text-muted-foreground size-4" />

                <span class="flex min-w-0 flex-col">
                    <span class="truncate">{{ document.title }}</span>
                    <span class="text-muted-foreground truncate text-xs">
                        {{ document.description ?? document.slug }}
                    </span>
                </span>

                <span class="sr-only">{{ searchableText(document) }}</span>
            </CommandItem>
        </CommandGroup>

        <Muted v-else-if="query.trim() !== ''" class="py-6 text-center"> Aucun résultat pour cette recherche. </Muted>
    </CommandList>
</template>
