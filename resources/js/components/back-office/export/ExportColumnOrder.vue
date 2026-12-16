<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { moveItem, type ColumnOption } from '@/lib/export';
import { ChevronDown, ChevronUp } from '@lucide/vue';

const props = defineProps<{ options: ColumnOption[] }>();

const columns = defineModel<string[]>({ required: true });

const columnLabel = (key: string): string => props.options.find((option) => option.key === key)?.label ?? key;
</script>

<template>
    <div v-if="columns.length > 0" class="grid gap-2">
        <Label>Ordre des colonnes</Label>
        <ol class="grid gap-1">
            <li v-for="(key, index) in columns" :key="key" class="flex items-center gap-2 text-sm">
                <span class="text-muted-foreground w-4 text-right tabular-nums">{{ index + 1 }}.</span>
                <span class="flex-1">{{ columnLabel(key) }}</span>
                <Button
                    type="button"
                    size="icon"
                    variant="ghost"
                    :disabled="index === 0"
                    :aria-label="`Monter la colonne ${columnLabel(key)}`"
                    @click="columns = moveItem(columns, index, -1)"
                >
                    <ChevronUp />
                </Button>
                <Button
                    type="button"
                    size="icon"
                    variant="ghost"
                    :disabled="index === columns.length - 1"
                    :aria-label="`Descendre la colonne ${columnLabel(key)}`"
                    @click="columns = moveItem(columns, index, 1)"
                >
                    <ChevronDown />
                </Button>
            </li>
        </ol>
        <p class="text-muted-foreground text-xs">Les colonnes sont écrites dans cet ordre, de gauche à droite.</p>
    </div>
</template>
