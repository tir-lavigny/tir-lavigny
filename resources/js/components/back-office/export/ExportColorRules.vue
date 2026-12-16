<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { findColorRule, moveItem, type ColorRule } from '@/lib/export';
import { ChevronDown, ChevronUp, Plus, RotateCcw, X } from '@lucide/vue';
import { computed } from 'vue';

const MAX_RULES = 20;
const NEW_RULE_COLOR = '#E4DFEC';

const props = defineProps<{ presets: ColorRule[]; titles: { title: string; count: number }[] }>();

const enabled = defineModel<boolean>('enabled', { required: true });
const rules = defineModel<ColorRule[]>('rules', { required: true });

const uncoloredTitles = computed(() => props.titles.filter(({ title }) => !findColorRule(title, rules.value)));

const add = (match = '') => {
    rules.value = [...rules.value, { match: match.slice(0, 100), color: NEW_RULE_COLOR }];
};

const remove = (index: number) => {
    rules.value = rules.value.filter((_, position) => position !== index);
};

const reset = () => {
    rules.value = props.presets.map((preset) => ({ ...preset }));
};
</script>

<template>
    <div class="grid gap-2">
        <div class="flex items-center justify-between">
            <Label for="export-colors">Colorer les lignes selon le titre</Label>
            <Switch id="export-colors" v-model="enabled" />
        </div>
        <template v-if="enabled">
            <p class="text-muted-foreground text-xs">
                La ligne prend la couleur de la première règle dont le texte figure dans le titre, sans tenir compte des majuscules ni des accents.
                Vos couleurs sont conservées dans ce navigateur.
            </p>
            <div v-for="(rule, index) in rules" :key="index" class="flex items-center gap-2">
                <Input v-model="rule.color" type="color" class="w-14 shrink-0 p-1" :aria-label="`Couleur ${index + 1}`" />
                <Input v-model="rule.match" placeholder="Le titre contient…" maxlength="100" :aria-label="`Titre ${index + 1}`" />
                <Button
                    type="button"
                    size="icon"
                    variant="ghost"
                    :disabled="index === 0"
                    aria-label="Monter la couleur"
                    @click="rules = moveItem(rules, index, -1)"
                >
                    <ChevronUp />
                </Button>
                <Button
                    type="button"
                    size="icon"
                    variant="ghost"
                    :disabled="index === rules.length - 1"
                    aria-label="Descendre la couleur"
                    @click="rules = moveItem(rules, index, 1)"
                >
                    <ChevronDown />
                </Button>
                <Button type="button" size="icon" variant="outline" aria-label="Supprimer la couleur" @click="remove(index)">
                    <X />
                </Button>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button type="button" size="sm" variant="outline" :disabled="rules.length >= MAX_RULES" @click="add()">
                    <Plus class="mr-2 size-4" /> Ajouter une couleur
                </Button>
                <Button type="button" size="sm" variant="ghost" @click="reset"> <RotateCcw class="mr-2 size-4" /> Réinitialiser </Button>
            </div>
            <div v-if="uncoloredTitles.length > 0" class="grid gap-2">
                <p class="text-muted-foreground text-xs">Titres sans couleur (cliquez pour en ajouter une) :</p>
                <div class="flex max-h-32 flex-wrap gap-2 overflow-y-auto">
                    <Button
                        v-for="{ title, count } in uncoloredTitles"
                        :key="title"
                        type="button"
                        size="sm"
                        variant="outline"
                        class="h-auto max-w-full py-1 text-left whitespace-normal"
                        :disabled="rules.length >= MAX_RULES"
                        @click="add(title)"
                    >
                        {{ title }} ({{ count }})
                    </Button>
                </div>
            </div>
        </template>
    </div>
</template>
