<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { usePasskeyRegister } from '@laravel/passkeys/vue';
import { passkeyErrorMessage } from '@/lib/passkeys';
import { LoaderCircle, Plus } from '@lucide/vue';
import { ref } from 'vue';

const emit = defineEmits<{
    success: [];
}>();

const defaultPasskeyName = (): string => {
    const userAgent = navigator.userAgent;

    const browser = [
        { pattern: /Edg|Edge/, name: 'Edge' },
        { pattern: /OPR|Opera|OPiOS/, name: 'Opera' },
        { pattern: /Firefox|FxiOS/, name: 'Firefox' },
        { pattern: /Chrome|CriOS/, name: 'Chrome' },
        { pattern: /Safari/, name: 'Safari' },
    ].find(({ pattern }) => pattern.test(userAgent))?.name;

    const device = [
        { pattern: /iPhone/, name: 'iPhone' },
        { pattern: /iPad|Macintosh(?=.*Mobile)/, name: 'iPad' },
        { pattern: /Android/, name: 'Android' },
        { pattern: /Mac/, name: 'Mac' },
        { pattern: /Windows/, name: 'Windows' },
        { pattern: /Linux/, name: 'Linux' },
    ].find(({ pattern }) => pattern.test(userAgent))?.name;

    return [browser, device].filter(Boolean).join(' sur ');
};

const name = ref('');
const showForm = ref(false);

const { register, isLoading, errorInstance, isSupported } = usePasskeyRegister({
    routes: {
        options: route('passkey.registration-options'),
        submit: route('passkey.store'),
    },
    onSuccess: () => {
        showForm.value = false;
        name.value = '';
        emit('success');
    },
});

const openForm = () => {
    name.value = defaultPasskeyName();
    showForm.value = true;
};

const submit = async () => {
    if (name.value.trim()) {
        await register(name.value.trim());
    }
};
</script>

<template>
    <p v-if="!isSupported" class="text-muted-foreground text-sm">Les clés d'accès ne sont pas prises en charge par ce navigateur.</p>

    <Button v-else-if="!showForm" variant="outline" data-test="add-passkey" @click="openForm">
        <Plus />
        Ajouter une clé d'accès
    </Button>

    <form v-else class="border-border bg-muted/50 space-y-4 rounded-lg border p-4" @submit.prevent="submit">
        <div class="grid gap-2">
            <Label for="passkey-name">Nom de la clé d'accès</Label>
            <Input id="passkey-name" v-model="name" type="text" placeholder="ex. MacBook, iPhone" autofocus />
            <p class="text-muted-foreground text-xs">Un nom vous aidera à reconnaître cette clé d'accès plus tard.</p>
        </div>

        <InputError v-if="errorInstance" :message="passkeyErrorMessage(errorInstance)" />

        <div class="flex gap-2">
            <Button type="submit" :disabled="isLoading || !name.trim()">
                <LoaderCircle v-if="isLoading" class="h-4 w-4 animate-spin" />
                Enregistrer la clé d'accès
            </Button>
            <Button type="button" variant="ghost" @click="showForm = false">Annuler</Button>
        </div>
    </form>
</template>
