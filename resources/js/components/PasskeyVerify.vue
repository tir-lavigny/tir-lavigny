<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { router } from '@inertiajs/vue3';
import { usePasskeyVerify } from '@laravel/passkeys/vue';
import { passkeyErrorMessage } from '@/lib/passkeys';
import { KeyRound, LoaderCircle } from '@lucide/vue';

const props = defineProps<{
    routes: {
        options: string;
        submit: string;
    };
    label: string;
    loadingLabel: string;
    separator: string;
}>();

const { verify, isLoading, errorInstance, isSupported } = usePasskeyVerify({
    routes: props.routes,
    onSuccess: (response) => {
        router.visit(response.redirect ?? route('dashboard'));
    },
});
</script>

<template>
    <div v-if="isSupported">
        <div class="grid gap-2">
            <Button type="button" variant="outline" class="w-full" :disabled="isLoading" data-test="passkey-verify" @click="verify">
                <LoaderCircle v-if="isLoading" class="h-4 w-4 animate-spin" />
                <KeyRound v-else class="h-4 w-4" />
                {{ isLoading ? loadingLabel : label }}
            </Button>
            <InputError v-if="errorInstance" class="text-center" :message="passkeyErrorMessage(errorInstance)" />
        </div>

        <div class="relative my-6">
            <div class="absolute inset-0 flex items-center">
                <Separator class="w-full" />
            </div>
            <div class="relative flex justify-center text-xs uppercase">
                <span class="bg-background text-muted-foreground px-2">{{ separator }}</span>
            </div>
        </div>
    </div>
</template>
