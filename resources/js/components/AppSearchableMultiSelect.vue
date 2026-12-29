<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Command, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { matchingOptions, type SearchableOption } from '@/lib/searchable-options';
import { cn } from '@/lib/utils';
import { Check, ChevronsUpDown, X } from '@lucide/vue';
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

const model = defineModel<string[]>({ default: () => [] });
const open = ref(false);

const selected = computed(() => props.options.filter((option) => model.value.includes(option.value)));
const summary = computed(() => {
    if (selected.value.length === 0) {
        return props.placeholder;
    }

    return selected.value.length === 1 ? selected.value[0].label : `${selected.value.length} sélectionnés`;
});

const toggle = (value: string): void => {
    model.value = model.value.includes(value) ? model.value.filter((selectedValue) => selectedValue !== value) : [...model.value, value];
};
</script>

<template>
    <div class="flex flex-col gap-2">
        <Popover v-model:open="open">
            <PopoverTrigger as-child>
                <Button
                    :id="id"
                    type="button"
                    variant="outline"
                    role="combobox"
                    :aria-expanded="open"
                    class="w-full justify-between px-3 font-normal"
                >
                    <span :class="cn('truncate', selected.length === 0 && 'text-muted-foreground')">{{ summary }}</span>
                    <ChevronsUpDown class="size-4 shrink-0 opacity-50" />
                </Button>
            </PopoverTrigger>
            <PopoverContent align="start" class="w-(--reka-popover-trigger-width) p-0">
                <Command v-slot="{ search }" :model-value="model" multiple :should-filter="false">
                    <CommandInput :placeholder="searchPlaceholder" :aria-label="searchPlaceholder" />
                    <CommandList>
                        <CommandGroup>
                            <CommandItem
                                v-for="option in matchingOptions(options, search)"
                                :key="option.value"
                                :value="option.value"
                                @select.prevent="toggle(option.value)"
                            >
                                <span
                                    :class="
                                        cn(
                                            'border-primary flex size-4 shrink-0 items-center justify-center rounded-sm border',
                                            model.includes(option.value) ? 'bg-primary' : 'opacity-50',
                                        )
                                    "
                                >
                                    <Check v-if="model.includes(option.value)" class="text-primary-foreground size-3" />
                                </span>
                                <span class="min-w-0 break-words">
                                    {{ option.label }}
                                    <span v-if="option.detail" class="text-muted-foreground">· {{ option.detail }}</span>
                                </span>
                            </CommandItem>
                        </CommandGroup>
                        <p v-if="matchingOptions(options, search).length === 0" class="py-6 text-center text-sm">{{ emptyMessage }}</p>
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>

        <ul v-if="selected.length > 1" class="flex flex-wrap gap-1">
            <li v-for="option in selected" :key="option.value">
                <Badge variant="secondary">
                    {{ option.label }}
                    <button type="button" class="cursor-pointer" :aria-label="`Retirer ${option.label}`" @click="toggle(option.value)">
                        <X class="size-3" />
                    </button>
                </Badge>
            </li>
        </ul>
    </div>
</template>
