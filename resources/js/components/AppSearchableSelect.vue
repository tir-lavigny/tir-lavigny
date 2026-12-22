<script lang="ts">
export interface SearchableOption {
    value: string;
    label: string;
    /** Shown after the label and searched with it, an email for instance. */
    detail?: string | null;
}
</script>

<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Command, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { normalizeSearch } from '@/lib/guide-search';
import { cn } from '@/lib/utils';
import { Check, ChevronsUpDown } from '@lucide/vue';
import { computed, ref } from 'vue';

const props = withDefaults(
    defineProps<{
        id?: string;
        options: SearchableOption[];
        placeholder?: string;
        searchPlaceholder?: string;
        emptyMessage?: string;
    }>(),
    {
        id: undefined,
        placeholder: 'Sélectionner',
        searchPlaceholder: 'Rechercher…',
        emptyMessage: 'Aucun résultat.',
    },
);

const model = defineModel<string>({ default: '' });
const open = ref(false);

const selected = computed(() => props.options.find((option) => option.value === model.value));

/** Every word typed must be in the option, in any order and whatever the accents. */
const matchingOptions = (search: string): SearchableOption[] => {
    const words = normalizeSearch(search).split(/\s+/).filter(Boolean);

    return props.options.filter((option) => {
        const text = normalizeSearch(`${option.label} ${option.detail ?? ''}`);

        return words.every((word) => text.includes(word));
    });
};

const select = (option: SearchableOption): void => {
    model.value = option.value;
    open.value = false;
};
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <Button :id="id" type="button" variant="outline" role="combobox" :aria-expanded="open" class="w-full justify-between px-3 font-normal">
                <span :class="cn('truncate', !selected && 'text-muted-foreground')">
                    {{ selected?.label ?? placeholder }}
                    <span v-if="selected?.detail">· {{ selected.detail }}</span>
                </span>
                <ChevronsUpDown class="size-4 shrink-0 opacity-50" />
            </Button>
        </PopoverTrigger>
        <PopoverContent align="start" class="w-(--reka-popover-trigger-width) p-0">
            <Command v-slot="{ search }" :model-value="model" :should-filter="false">
                <CommandInput :placeholder="searchPlaceholder" :aria-label="searchPlaceholder" />
                <CommandList>
                    <CommandGroup>
                        <CommandItem v-for="option in matchingOptions(search)" :key="option.value" :value="option.value" @select="select(option)">
                            <Check :class="option.value === model ? 'opacity-100' : 'opacity-0'" />
                            <span class="min-w-0 break-words">
                                {{ option.label }}
                                <span v-if="option.detail" class="text-muted-foreground">· {{ option.detail }}</span>
                            </span>
                        </CommandItem>
                    </CommandGroup>
                    <p v-if="matchingOptions(search).length === 0" class="py-6 text-center text-sm">{{ emptyMessage }}</p>
                </CommandList>
            </Command>
        </PopoverContent>
    </Popover>
</template>
