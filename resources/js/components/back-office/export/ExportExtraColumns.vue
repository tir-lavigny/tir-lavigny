<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { moveItem, type ExtraColumn } from '@/lib/export';
import { ChevronDown, ChevronUp, Plus, X } from '@lucide/vue';

const MAX_EXTRA_COLUMNS = 20;

defineProps<{ description: string }>();

const extraColumns = defineModel<ExtraColumn[]>({ required: true });

const add = () => {
    extraColumns.value = [...extraColumns.value, { header: '', width: null }];
};

const remove = (index: number) => {
    extraColumns.value = extraColumns.value.filter((_, position) => position !== index);
};
</script>

<template>
    <div class="grid gap-2">
        <div class="flex items-center justify-between">
            <Label>Colonnes supplémentaires</Label>
            <Button type="button" size="sm" variant="outline" :disabled="extraColumns.length >= MAX_EXTRA_COLUMNS" @click="add">
                <Plus class="mr-2 size-4" /> Ajouter
            </Button>
        </div>
        <p class="text-muted-foreground text-xs">{{ description }}</p>
        <div v-for="(extra, index) in extraColumns" :key="index" class="flex items-center gap-2">
            <Input v-model="extra.header" :placeholder="`En-tête ${index + 1}`" maxlength="100" />
            <Input v-model.number="extra.width" type="number" min="1" max="255" placeholder="auto" class="w-24" aria-label="Largeur (auto si vide)" />
            <Button
                type="button"
                size="icon"
                variant="ghost"
                :disabled="index === 0"
                aria-label="Monter la colonne"
                @click="extraColumns = moveItem(extraColumns, index, -1)"
            >
                <ChevronUp />
            </Button>
            <Button
                type="button"
                size="icon"
                variant="ghost"
                :disabled="index === extraColumns.length - 1"
                aria-label="Descendre la colonne"
                @click="extraColumns = moveItem(extraColumns, index, 1)"
            >
                <ChevronDown />
            </Button>
            <Button type="button" size="icon" variant="outline" aria-label="Supprimer la colonne" @click="remove(index)">
                <X />
            </Button>
        </div>
    </div>
</template>
