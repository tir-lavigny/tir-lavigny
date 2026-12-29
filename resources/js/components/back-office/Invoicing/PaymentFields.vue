<script setup lang="ts">
import AppSearchableSelect from '@/components/AppSearchableSelect.vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { computed } from 'vue';

const NO_CUSTOMER = 'none';

const props = defineProps<{
    /** Left out when the payment is registered from an invoice: it then belongs to the customer of the invoice. */
    billingCustomers?: Array<{ id: number; name: string }>;
    methods: Array<{ value: string; label: string }>;
    errors: any;
    amountDisabled?: boolean;
    amountHint?: string | null;
}>();

const amount = defineModel<string>('amount', { default: '' });
const paymentDate = defineModel<string>('paymentDate', { default: '' });
const method = defineModel<string>('method', { default: '' });
const reference = defineModel<string>('reference', { default: '' });
const notes = defineModel<string>('notes', { default: '' });
const billingCustomerId = defineModel<number | null>('billingCustomerId', { default: null });

const customerOptions = computed(() => [
    { value: NO_CUSTOMER, label: 'Non identifié' },
    ...(props.billingCustomers ?? []).map((customer) => ({ value: String(customer.id), label: customer.name })),
]);

const selectedCustomer = computed({
    get: () => (billingCustomerId.value === null ? NO_CUSTOMER : String(billingCustomerId.value)),
    set: (value: string) => {
        billingCustomerId.value = value === NO_CUSTOMER ? null : Number(value);
    },
});
</script>

<template>
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div v-if="billingCustomers" class="grid gap-2 md:col-span-2">
            <Label for="billing_customer_id">Client</Label>
            <AppSearchableSelect
                id="billing_customer_id"
                v-model="selectedCustomer"
                :options="customerOptions"
                search-placeholder="Rechercher un client…"
                empty-message="Aucun client trouvé."
            />
            <p class="text-muted-foreground text-xs">
                Client à qui revient le montant non alloué. Le paiement peut régler les factures d’autres clients.
            </p>
            <InputError :message="errors.billing_customer_id" />
        </div>

        <div class="grid gap-2">
            <Label for="amount">Montant</Label>
            <Input
                id="amount"
                :model-value="amount"
                type="number"
                min="0.01"
                step="0.01"
                :disabled="amountDisabled"
                @update:model-value="amount = String($event)"
            />
            <p v-if="amountHint" class="text-muted-foreground text-xs">{{ amountHint }}</p>
            <InputError :message="errors.amount" />
        </div>

        <div class="grid gap-2">
            <Label for="payment_date">Date du paiement</Label>
            <Input id="payment_date" v-model="paymentDate" type="date" />
            <InputError :message="errors.payment_date" />
        </div>

        <div class="grid gap-2">
            <Label for="method">Moyen de paiement</Label>
            <Select v-model="method">
                <SelectTrigger id="method" class="w-full">
                    <SelectValue placeholder="Sélectionner un moyen" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem v-for="item in methods" :key="item.value" :value="item.value">{{ item.label }}</SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="errors.method" />
        </div>

        <div class="grid gap-2">
            <Label for="reference">Référence</Label>
            <Input id="reference" v-model="reference" placeholder="Référence bancaire, reçu, etc." />
            <InputError :message="errors.reference" />
        </div>

        <div class="grid gap-2 md:col-span-2">
            <Label for="notes">Notes</Label>
            <Textarea id="notes" v-model="notes" rows="3" placeholder="Informations complémentaires" />
            <InputError :message="errors.notes" />
        </div>
    </div>
</template>
