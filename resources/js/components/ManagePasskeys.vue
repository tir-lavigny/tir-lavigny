<script setup lang="ts">
import HeadingSmall from '@/components/HeadingSmall.vue';
import PasskeyItem from '@/components/PasskeyItem.vue';
import PasskeyRegister from '@/components/PasskeyRegister.vue';
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from '@/components/ui/empty';
import { type Passkey } from '@/types';
import { router } from '@inertiajs/vue3';
import { KeyRound } from '@lucide/vue';
import { toast } from 'vue-sonner';

defineProps<{
    passkeys: Passkey[];
}>();

const remove = (id: number) => {
    router.delete(route('passkey.destroy', id), {
        preserveScroll: true,
        onSuccess: () => toast.success("Clé d'accès supprimée."),
        onError: () => toast.error("La clé d'accès n'a pas pu être supprimée."),
    });
};

const onRegistered = () => {
    toast.success("Clé d'accès ajoutée.");
    router.reload({ only: ['passkeys'] });
};
</script>

<template>
    <div class="space-y-6">
        <HeadingSmall
            title="Clés d'accès (passkeys)"
            description="Connectez-vous sans mot de passe grâce à l'empreinte digitale, la reconnaissance faciale ou le code de votre appareil. L'authentification à deux facteurs reste disponible en secours."
        />

        <div class="overflow-hidden rounded-lg border">
            <template v-if="passkeys.length">
                <PasskeyItem v-for="passkey in passkeys" :key="passkey.id" :passkey="passkey" @remove="remove" />
            </template>
            <Empty v-else>
                <EmptyHeader>
                    <EmptyMedia variant="icon">
                        <KeyRound />
                    </EmptyMedia>
                    <EmptyTitle>Aucune clé d'accès</EmptyTitle>
                    <EmptyDescription>Ajoutez une clé d'accès pour vous connecter sans mot de passe.</EmptyDescription>
                </EmptyHeader>
            </Empty>
        </div>

        <PasskeyRegister @success="onRegistered" />
    </div>
</template>
