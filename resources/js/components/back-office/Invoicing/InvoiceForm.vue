<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import AppSearchableMultiSelect from '@/components/AppSearchableMultiSelect.vue';
import AppSearchableSelect from '@/components/AppSearchableSelect.vue';
import AppTooltipIconButton from '@/components/AppTooltipIconButton.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { useTotalsPreview } from '@/composables/useTotalsPreview';
import { useForm } from '@inertiajs/vue3';
import { Info, Plus, Trash2 } from '@lucide/vue';
import { computed, onMounted, watch } from 'vue';

export interface InvoiceLineForm {
    type: string;
    description: string;
    quantity: string;
    unit_price: string;
    product_id: number | null;
    metadata: any;
}

export interface InvoiceFormDefaults {
    /** The customer of an existing draft. */
    billing_customer_id?: number | string;
    /** The customers and members to invoice, one draft each: `customer:1`, `member:2`. */
    recipients?: string[];
    type: string;
    subject: string;
    delivery_method: string;
    issue_date: string;
    due_date: string;
    items: InvoiceLineForm[];
}

interface InvoiceTotalsPreview {
    lines: Array<{ total_cents: number; total: string }>;
    subtotal_cents: number;
    subtotal: string;
    discounts_cents: number;
    discounts: string;
    total_cents: number;
    total: string;
}

const props = defineProps<{
    formDefaults: InvoiceFormDefaults;
    billingCustomers: Array<{ id: number; name: string; email: string | null; preferred_invoice_delivery: string }>;
    /** Members without billing customer: it is created with their invoice. */
    members?: Array<{ id: number; name: string; email: string | null }>;
    deliveryMethods: Array<{ value: string; label: string }>;
    itemTypes: Array<{ value: string; label: string; description: string }>;
    invoiceTypes: Array<{ value: string; label: string }>;
    previewUrl: string;
    submitLabel: string;
    onSubmit: (form: any) => void;
}>();

const NO_TOTAL = '–';
const PREFERRED_DELIVERY = 'preferred';

const blankLine = (): InvoiceLineForm => ({
    type: 'product',
    description: '',
    quantity: '1',
    unit_price: '',
    product_id: null,
    metadata: null,
});

const initialItems = props.formDefaults.items.length > 0 ? props.formDefaults.items : [blankLine()];

const form = useForm<any>({
    ...props.formDefaults,
    items: initialItems,
});

const acceptsSeveralRecipients = props.formDefaults.recipients !== undefined;

const customerOptions = computed(() =>
    props.billingCustomers.map((customer) => ({ value: String(customer.id), label: customer.name, detail: customer.email })),
);

const recipientOptions = computed(() =>
    [
        ...props.billingCustomers.map((customer) => ({
            value: `customer:${customer.id}`,
            label: customer.name,
            detail: customer.email,
            email: customer.email,
            delivery: customer.preferred_invoice_delivery,
        })),
        ...(props.members ?? []).map((member) => ({
            value: `member:${member.id}`,
            label: member.name,
            detail: [member.email, 'nouveau client'].filter(Boolean).join(' · '),
            email: member.email,
            delivery: 'email',
        })),
    ].sort((a, b) => a.label.localeCompare(b.label, 'fr')),
);

const selectedRecipients = computed(() => {
    const selected: string[] = acceptsSeveralRecipients ? form.recipients : [`customer:${form.billing_customer_id}`];

    return recipientOptions.value.filter((option) => selected.includes(option.value));
});
const recipientsWithoutEmail = computed(() => selectedRecipients.value.filter((recipient) => !recipient.email));
const availableDeliveryMethods = computed(() => [
    ...(selectedRecipients.value.length > 1 ? [{ value: PREFERRED_DELIVERY, label: 'Selon la préférence de chaque client' }] : []),
    ...props.deliveryMethods.filter(
        (method) => method.value !== 'email' || (selectedRecipients.value.length > 0 && recipientsWithoutEmail.value.length === 0),
    ),
]);

watch(selectedRecipients, (recipients, previous) => {
    if (recipients.length === 1 && recipients[0].value !== (previous.length === 1 ? previous[0].value : null)) {
        form.delivery_method = recipients[0].email ? recipients[0].delivery : 'postal';
    }

    if (recipients.length > 1 && (previous.length < 2 || (form.delivery_method === 'email' && recipientsWithoutEmail.value.length > 0))) {
        form.delivery_method = PREFERRED_DELIVERY;
    }
});

const recipientsError = computed(
    () =>
        form.errors.recipients ??
        Object.entries(form.errors).find(([key]) => key.startsWith('billing_customer_ids') || key.startsWith('member_ids'))?.[1],
);
const submitText = computed(() => (selectedRecipients.value.length > 1 ? `Créer ${selectedRecipients.value.length} brouillons` : props.submitLabel));

const { totals, fetchPreview, schedulePreview } = useTotalsPreview<InvoiceTotalsPreview>(
    () => props.previewUrl,
    () => form.items,
);

watch(
    () => form.items,
    () => schedulePreview(),
    { deep: true },
);

watch(
    () => props.formDefaults,
    (defaults) => {
        form.defaults(defaults);
        form.reset();
        schedulePreview();
    },
    { deep: true },
);

onMounted(() => {
    if (recipientsWithoutEmail.value.length > 0) {
        form.delivery_method = 'postal';
    }

    fetchPreview();
});

const addLine = (type = 'product') => {
    form.items.push({ ...blankLine(), type });
};

const removeLine = (index: number | string) => {
    form.items.splice(Number(index), 1);
};

const recipientIds = (prefix: string): number[] =>
    form.recipients.filter((recipient: string) => recipient.startsWith(prefix)).map((recipient: string) => Number(recipient.slice(prefix.length)));

const handleSubmit = () => {
    if (acceptsSeveralRecipients) {
        form.transform((data: any) => ({
            ...data,
            billing_customer_ids: recipientIds('customer:'),
            member_ids: recipientIds('member:'),
            delivery_method: data.delivery_method === PREFERRED_DELIVERY ? null : data.delivery_method,
        }));
    }

    props.onSubmit(form);
};

const lineTotal = (index: number | string): string => totals.value?.lines[Number(index)]?.total ?? NO_TOTAL;

const isPositiveDiscount = (item: InvoiceLineForm): boolean => item.type === 'discount' && Number(item.unit_price) > 0;
</script>

<template>
    <form class="flex flex-col gap-6" @submit.prevent="handleSubmit">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div v-if="acceptsSeveralRecipients" class="grid gap-2 md:col-span-2">
                <Label for="recipients">Clients à facturer</Label>
                <AppSearchableMultiSelect
                    id="recipients"
                    v-model="form.recipients"
                    :options="recipientOptions"
                    placeholder="Sélectionner un ou plusieurs clients"
                    search-placeholder="Rechercher un client…"
                    empty-message="Aucun client trouvé."
                />
                <p v-if="selectedRecipients.length > 1" class="text-muted-foreground text-xs">
                    Un brouillon identique est créé pour chaque client. Chacun peut ensuite être modifié séparément.
                </p>
                <InputError :message="recipientsError" />
            </div>

            <div v-else class="grid gap-2 md:col-span-2">
                <Label for="billing_customer_id">Client de facturation</Label>
                <AppSearchableSelect
                    id="billing_customer_id"
                    v-model="form.billing_customer_id"
                    :options="customerOptions"
                    placeholder="Sélectionner un client"
                    search-placeholder="Rechercher un client…"
                    empty-message="Aucun client trouvé."
                />
                <InputError :message="form.errors.billing_customer_id" />
            </div>

            <div class="grid gap-2 md:col-span-2">
                <Label for="subject">Objet (facultatif)</Label>
                <Input id="subject" v-model="form.subject" type="text" maxlength="60" placeholder="Voyage 2026" />
                <p class="text-muted-foreground text-xs">Imprimé à côté du numéro de facture. Il permet de retrouver ces factures dans la liste.</p>
                <InputError :message="form.errors.subject" />
            </div>

            <div class="grid content-start gap-2">
                <div class="flex items-center gap-1">
                    <Label for="type">Type de facture</Label>
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <Info class="text-muted-foreground h-4 w-4" />
                        </TooltipTrigger>
                        <TooltipContent> « Cotisation » compte la facture parmi les cotisations dans les filtres et les exports. </TooltipContent>
                    </Tooltip>
                </div>
                <Select v-model="form.type">
                    <SelectTrigger id="type" class="w-full">
                        <SelectValue placeholder="Sélectionner un type" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem v-for="type in invoiceTypes" :key="type.value" :value="type.value">{{ type.label }}</SelectItem>
                    </SelectContent>
                </Select>
                <InputError :message="form.errors.type" />
            </div>

            <div class="grid content-start gap-2">
                <div class="flex items-center gap-1">
                    <Label for="delivery_method">Mode d'envoi</Label>
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <Info class="text-muted-foreground h-4 w-4" />
                        </TooltipTrigger>
                        <TooltipContent> Email nécessite une adresse email valide. Postal prépare la facture pour l'impression. </TooltipContent>
                    </Tooltip>
                </div>
                <Select v-model="form.delivery_method">
                    <SelectTrigger id="delivery_method" class="w-full">
                        <SelectValue placeholder="Sélectionner un mode" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem v-for="method in availableDeliveryMethods" :key="method.value" :value="method.value">{{
                            method.label
                        }}</SelectItem>
                    </SelectContent>
                </Select>
                <p v-if="recipientsWithoutEmail.length > 0" class="text-muted-foreground text-xs">
                    <template v-if="selectedRecipients.length === 1">Ce client n'a pas d'adresse email. Envoi postal uniquement.</template>
                    <template v-else>Sans adresse email, envoi postal : {{ recipientsWithoutEmail.map(({ label }) => label).join(', ') }}.</template>
                </p>
                <InputError :message="form.errors.delivery_method" />
            </div>

            <div class="grid gap-2">
                <Label for="issue_date">Date d'émission</Label>
                <Input id="issue_date" v-model="form.issue_date" type="date" />
                <InputError :message="form.errors.issue_date" />
            </div>

            <div class="grid gap-2">
                <Label for="due_date">Échéance</Label>
                <Input id="due_date" v-model="form.due_date" type="date" required />
                <InputError :message="form.errors.due_date" />
            </div>
        </div>

        <div class="flex flex-col gap-3">
            <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                <Label>Lignes de facture</Label>
                <div class="flex gap-2">
                    <Button type="button" variant="outline" @click="addLine()"> <Plus class="mr-2 h-4 w-4" /> Ligne </Button>
                    <Button type="button" variant="outline" @click="addLine('discount')"> <Plus class="mr-2 h-4 w-4" /> Remise </Button>
                </div>
            </div>

            <p v-if="form.errors.items" class="text-destructive text-sm">{{ form.errors.items }}</p>

            <div class="border-sidebar-border/70 dark:border-sidebar-border overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50">
                        <tr>
                            <th class="w-36 px-3 py-2 text-left font-medium">
                                <span class="inline-flex items-center gap-1">
                                    Type
                                    <Tooltip>
                                        <TooltipTrigger as-child>
                                            <Info class="text-muted-foreground h-4 w-4" />
                                        </TooltipTrigger>
                                        <TooltipContent class="max-w-xs">
                                            <ul class="flex flex-col gap-1">
                                                <li v-for="type in itemTypes" :key="type.value">
                                                    <span class="font-medium">{{ type.label }}</span> — {{ type.description }}
                                                </li>
                                            </ul>
                                        </TooltipContent>
                                    </Tooltip>
                                </span>
                            </th>
                            <th class="px-3 py-2 text-left font-medium">Description</th>
                            <th class="w-28 px-3 py-2 text-left font-medium">Quantité</th>
                            <th class="w-36 px-3 py-2 text-left font-medium">Prix unitaire</th>
                            <th class="w-28 px-3 py-2 text-right font-medium">Total</th>
                            <th class="w-12 px-3 py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(item, index) in form.items" :key="index" class="border-sidebar-border/70 dark:border-sidebar-border border-t">
                            <td class="px-3 py-2">
                                <Select v-model="item.type">
                                    <SelectTrigger class="w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="type in itemTypes" :key="type.value" :value="type.value">{{ type.label }}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </td>
                            <td class="px-3 py-2">
                                <Input v-model="item.description" type="text" placeholder="Description" maxlength="500" required />
                                <InputError :message="form.errors[`items.${index}.description`]" />
                            </td>
                            <td class="px-3 py-2">
                                <Input v-model="item.quantity" type="number" step="0.001" min="0.001" required />
                                <InputError :message="form.errors[`items.${index}.quantity`]" />
                            </td>
                            <td class="px-3 py-2">
                                <Input
                                    v-model="item.unit_price"
                                    type="number"
                                    step="0.01"
                                    :max="item.type === 'discount' ? 0 : undefined"
                                    :placeholder="item.type === 'discount' ? '-10.00' : undefined"
                                    :aria-label="`Prix unitaire de la ligne ${Number(index) + 1}`"
                                    required
                                />
                                <InputError
                                    :message="
                                        isPositiveDiscount(item)
                                            ? 'Une remise se saisit avec un montant négatif.'
                                            : form.errors[`items.${index}.unit_price`]
                                    "
                                />
                            </td>
                            <td class="px-3 py-2 text-right font-mono">{{ lineTotal(index) }}</td>
                            <td class="px-3 py-2">
                                <AppTooltipIconButton label="Supprimer cette ligne" @click="removeLine(index)">
                                    <Trash2 class="h-4 w-4" />
                                </AppTooltipIconButton>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex flex-col items-end gap-1 text-sm">
            <div>
                Sous-total: <span class="font-mono">{{ totals?.subtotal ?? NO_TOTAL }}</span>
            </div>
            <div>
                Remises: <span class="font-mono">{{ totals?.discounts ?? NO_TOTAL }}</span>
            </div>
            <div class="text-base font-semibold">
                Total: <span class="font-mono">{{ totals?.total ?? NO_TOTAL }}</span>
            </div>
            <p v-if="!totals" class="text-muted-foreground text-xs">Les totaux s’affichent dès que les lignes sont complètes et valides.</p>
        </div>

        <div class="flex justify-end">
            <Button type="submit" :disabled="form.processing">{{ submitText }}</Button>
        </div>
    </form>
</template>
