<script setup lang="ts">
import { Checkbox } from '@/components/ui/checkbox';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import type { ColumnOption } from '@/lib/export';

defineProps<{ options: ColumnOption[] }>();

const selected = defineModel<string[]>({ required: true });

const toggle = (key: string) => {
    selected.value = selected.value.includes(key) ? selected.value.filter((column) => column !== key) : [...selected.value, key];
};
</script>

<template>
    <div class="grid grid-cols-2 gap-2">
        <label v-for="column in options" :key="column.key" class="flex items-center gap-2 text-sm">
            <Checkbox :model-value="selected.includes(column.key)" :aria-description="column.description" @update:model-value="toggle(column.key)" />
            <Tooltip v-if="column.description">
                <TooltipTrigger as-child>
                    <span class="decoration-muted-foreground underline decoration-dotted underline-offset-4">{{ column.label }}</span>
                </TooltipTrigger>
                <TooltipContent class="max-w-64">
                    <p>{{ column.description }}</p>
                </TooltipContent>
            </Tooltip>
            <template v-else>{{ column.label }}</template>
        </label>
    </div>
</template>
