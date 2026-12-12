<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import TwoFactorCodeInput from '@/components/TwoFactorCodeInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from '@lucide/vue';
import { computed, ref } from 'vue';

const useRecoveryCode = ref(false);

const form = useForm({
    code: '',
    recovery_code: '',
});

const content = computed(() =>
    useRecoveryCode.value
        ? {
              title: 'Code de récupération',
              description: "Confirmez l'accès à votre compte en saisissant l'un de vos codes de récupération.",
              toggle: "Utiliser un code d'authentification",
          }
        : {
              title: "Code d'authentification",
              description: "Saisissez le code à 6 chiffres affiché par votre application d'authentification ou votre gestionnaire de mots de passe.",
              toggle: 'Utiliser un code de récupération',
          },
);

const submit = () => {
    form.transform((data) => (useRecoveryCode.value ? { recovery_code: data.recovery_code } : { code: data.code })).post(
        route('two-factor.login.store'),
        {
            onError: () => form.reset('code', 'recovery_code'),
        },
    );
};

const toggleMode = () => {
    useRecoveryCode.value = !useRecoveryCode.value;
    form.clearErrors();
    form.reset();
};
</script>

<template>
    <AuthLayout :title="content.title" :description="content.description">
        <Head title="Authentification à deux facteurs" />

        <form class="space-y-6" @submit.prevent="submit">
            <div v-if="!useRecoveryCode" class="flex flex-col items-center gap-3">
                <TwoFactorCodeInput v-model="form.code" :disabled="form.processing" :invalid="!!form.errors.code" @complete="submit" />
                <InputError :message="form.errors.code" />
            </div>

            <div v-else class="grid gap-2">
                <Label for="recovery_code">Code de récupération</Label>
                <Input id="recovery_code" v-model="form.recovery_code" autocomplete="off" autofocus required placeholder="xxxxxxxxxx-xxxxxxxxxx" />
                <InputError :message="form.errors.recovery_code" />
            </div>

            <Button type="submit" class="w-full" :disabled="form.processing || (!useRecoveryCode && form.code.length < 6)">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                Continuer
            </Button>

            <div class="text-muted-foreground text-center text-sm">
                ou
                <button type="button" class="text-foreground underline underline-offset-4" @click="toggleMode">{{ content.toggle }}</button>
            </div>
        </form>
    </AuthLayout>
</template>
