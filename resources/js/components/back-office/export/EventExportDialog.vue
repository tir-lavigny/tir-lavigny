<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { appendColumnParams, downloadUrl, type ColorRule, type ExtraColumn } from '@/lib/export';
import { Download } from '@lucide/vue';
import { computed, onScopeDispose, ref, watch } from 'vue';
import ExportColorRules from './ExportColorRules.vue';
import ExportColumnChoices from './ExportColumnChoices.vue';
import ExportColumnOrder from './ExportColumnOrder.vue';
import ExportExtraColumns from './ExportExtraColumns.vue';

const COLORS_STORAGE_KEY = 'event-export-colors';
const PREVIEW_DELAY_MS = 300;

const props = defineProps<{
    columns: Record<string, string>;
    columnDescriptions: Record<string, string>;
    defaultColumns: string[];
    colorPresets: ColorRule[];
}>();

const open = defineModel<boolean>('open', { required: true });

const periodMode = ref<'year' | 'dates'>('year');
const year = ref<number | string>(new Date().getFullYear());
const from = ref('');
const to = ref('');
const format = ref('xlsx');
const selectedColumns = ref([...props.defaultColumns]);
const extraColumns = ref<ExtraColumn[]>([]);

const columnOptions = computed(() =>
    Object.entries(props.columns).map(([key, label]) => ({ key, label, description: props.columnDescriptions[key] })),
);

const isColorRule = (value: unknown): value is ColorRule => {
    const rule = value as Partial<ColorRule> | null;

    return typeof rule?.match === 'string' && typeof rule.color === 'string' && /^#[0-9a-f]{6}$/i.test(rule.color);
};

const loadColors = (): { enabled: boolean; rules: ColorRule[] } => {
    try {
        const saved = JSON.parse(localStorage.getItem(COLORS_STORAGE_KEY) ?? 'null');

        if (typeof saved?.enabled === 'boolean' && Array.isArray(saved.rules)) {
            return { enabled: saved.enabled, rules: saved.rules.filter(isColorRule) };
        }
    } catch {
        // Unreadable storage: start from the presets.
    }

    return { enabled: true, rules: props.colorPresets.map((preset) => ({ ...preset })) };
};

const colors = ref(loadColors());

watch(
    colors,
    (value) => {
        try {
            localStorage.setItem(COLORS_STORAGE_KEY, JSON.stringify(value));
        } catch {
            // Storage is blocked or full: the colours still apply to this export.
        }
    },
    { deep: true },
);

const periodError = computed(() => {
    if (periodMode.value === 'year') {
        const value = Number(year.value);

        return Number.isInteger(value) && value >= 2000 && value <= 2100 ? null : 'Saisissez une année entre 2000 et 2100.';
    }

    if (!from.value || !to.value) {
        return 'Choisissez une date de début et une date de fin.';
    }

    return from.value <= to.value ? null : 'La date de fin doit être égale ou postérieure à la date de début.';
});

const periodQuery = computed(() =>
    new URLSearchParams(periodMode.value === 'year' ? { year: String(year.value) } : { from: from.value, to: to.value }).toString(),
);

const preview = ref<{ count: number; titles: { title: string; count: number }[] } | null>(null);
const previewFailed = ref(false);
let previewTimer: ReturnType<typeof setTimeout> | undefined;
let previewRequest: AbortController | undefined;

const cancelPreview = () => {
    clearTimeout(previewTimer);
    previewRequest?.abort();
};

const loadPreview = async (query: string) => {
    const request = new AbortController();
    previewRequest = request;

    try {
        const response = await fetch(`${route('bo.events.export-preview')}?${query}`, {
            headers: { Accept: 'application/json' },
            signal: request.signal,
        });

        if (!response.ok) {
            throw new Error(`Preview failed with status ${response.status}`);
        }

        const data = await response.json();

        if (!request.signal.aborted) {
            preview.value = data;
        }
    } catch {
        if (!request.signal.aborted) {
            previewFailed.value = true;
        }
    }
};

watch(
    [open, periodQuery],
    () => {
        cancelPreview();
        preview.value = null;
        previewFailed.value = false;

        if (open.value && !periodError.value) {
            const query = periodQuery.value;
            previewTimer = setTimeout(() => loadPreview(query), PREVIEW_DELAY_MS);
        }
    },
    { immediate: true },
);

onScopeDispose(cancelPreview);

const periodMessage = computed(() => {
    if (periodError.value) {
        return periodError.value;
    }
    if (previewFailed.value) {
        return "Impossible de compter les événements. L'export reste possible.";
    }
    if (!preview.value) {
        return 'Recherche des événements…';
    }
    if (preview.value.count === 0) {
        return 'Aucun événement sur cette période.';
    }

    return preview.value.count === 1 ? '1 événement à exporter.' : `${preview.value.count} événements à exporter.`;
});

const canExport = computed(() => !periodError.value && selectedColumns.value.length > 0 && preview.value?.count !== 0);

const download = () => {
    const params = new URLSearchParams(periodQuery.value);
    params.set('format', format.value);
    appendColumnParams(params, selectedColumns.value, extraColumns.value);

    if (format.value === 'xlsx' && colors.value.enabled) {
        colors.value.rules
            .filter((rule) => rule.match.trim() !== '')
            .forEach((rule, index) => {
                params.set(`color_rules[${index}][match]`, rule.match.trim());
                params.set(`color_rules[${index}][color]`, rule.color);
            });
    }

    downloadUrl(`${route('bo.events.export')}?${params.toString()}`);
    open.value = false;
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>Exporter les événements</DialogTitle>
                <DialogDescription>
                    L'export reprend tous les événements qui débutent dans la période choisie, sans tenir compte de la recherche.
                </DialogDescription>
            </DialogHeader>
            <div class="grid gap-4">
                <div class="grid gap-2">
                    <Label>Période</Label>
                    <Tabs v-model="periodMode">
                        <TabsList class="w-full">
                            <TabsTrigger value="year">Année</TabsTrigger>
                            <TabsTrigger value="dates">Dates personnalisées</TabsTrigger>
                        </TabsList>
                        <TabsContent value="year">
                            <Input v-model="year" type="number" min="2000" max="2100" aria-label="Année" />
                        </TabsContent>
                        <TabsContent value="dates" class="grid grid-cols-2 gap-2">
                            <div class="grid gap-2">
                                <Label for="export-from">Du</Label>
                                <Input id="export-from" v-model="from" type="date" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="export-to">Au (inclus)</Label>
                                <Input id="export-to" v-model="to" type="date" :min="from" />
                            </div>
                        </TabsContent>
                    </Tabs>
                    <p class="text-muted-foreground text-xs" aria-live="polite">{{ periodMessage }}</p>
                </div>
                <div class="grid gap-2">
                    <Label for="export-format">Format</Label>
                    <Select v-model="format">
                        <SelectTrigger id="export-format" class="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="xlsx">Excel (.xlsx)</SelectItem>
                            <SelectItem value="csv">CSV (.csv)</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div class="grid gap-2">
                    <Label>Colonnes</Label>
                    <ExportColumnChoices v-model="selectedColumns" :options="columnOptions" />
                    <p v-if="selectedColumns.length === 0" class="text-destructive text-xs">Sélectionnez au moins une colonne à exporter.</p>
                </div>
                <ExportColumnOrder v-model="selectedColumns" :options="columnOptions" />
                <ExportExtraColumns
                    v-model="extraColumns"
                    description="Colonnes vides ajoutées après les données de l'événement. Laissez la largeur vide pour l'ajuster au contenu (Excel uniquement)."
                />
                <ExportColorRules
                    v-if="format === 'xlsx'"
                    v-model:enabled="colors.enabled"
                    v-model:rules="colors.rules"
                    :presets="colorPresets"
                    :titles="preview?.titles ?? []"
                />
                <p v-else class="text-muted-foreground text-xs">Les couleurs ne sont disponibles qu'au format Excel.</p>
            </div>
            <DialogFooter>
                <Button variant="outline" @click="open = false">Annuler</Button>
                <Button :disabled="!canExport" @click="download"><Download class="mr-2 size-4" /> Exporter</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
