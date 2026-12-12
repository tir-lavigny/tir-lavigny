<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import TwoFactorCodeInput from '@/components/TwoFactorCodeInput.vue';
import TwoFactorRecoveryCodes from '@/components/TwoFactorRecoveryCodes.vue';
import TwoFactorSecretKey from '@/components/TwoFactorSecretKey.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Stepper, StepperItem, StepperSeparator, StepperTitle } from '@/components/ui/stepper';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Check, Copy, Info, KeyRound, LoaderCircle, ShieldCheck } from '@lucide/vue';
import { useClipboard } from '@vueuse/core';
import { computed, ref } from 'vue';

type Step = 'start' | 'scan' | 'recovery';

const props = defineProps<{
    step: Step;
    qrCodeSvg?: string;
    otpauthUrl?: string;
    secretKey?: string;
    recoveryCodes?: string[];
}>();

const steps: { step: Step; title: string }[] = [
    { step: 'start', title: 'Activer' },
    { step: 'scan', title: 'Configurer' },
    { step: 'recovery', title: 'Sauvegarder' },
];

const currentStep = computed(() => steps.findIndex(({ step }) => step === props.step) + 1);

const content = computed(
    () =>
        ({
            start: {
                title: 'Sécurisez votre compte',
                description: "L'authentification à deux facteurs est désormais obligatoire pour accéder au back-office.",
            },
            scan: {
                title: 'Configurez votre application',
                description: "Ajoutez votre compte dans une application d'authentification ou dans votre gestionnaire de mots de passe.",
            },
            recovery: {
                title: 'Sauvegardez vos codes de récupération',
                description: "Ils vous permettront de vous connecter si vous perdez l'accès à votre application d'authentification.",
            },
        })[props.step],
);

const enableForm = useForm({ force: false });
const enable = (force = false) => {
    enableForm.force = force;
    enableForm.post(route('two-factor.enable'), { preserveScroll: true });
};

const confirmForm = useForm({ code: '' });
const confirm = () => {
    if (confirmForm.processing || confirmForm.code.length < 6) {
        return;
    }

    confirmForm.post(route('two-factor.confirm'), {
        errorBag: 'confirmTwoFactorAuthentication',
        preserveScroll: true,
        onError: () => confirmForm.reset('code'),
    });
};

const { copy: copyOtpauthUrl, copied: otpauthUrlCopied } = useClipboard({ legacy: true });

const hasSavedRecoveryCodes = ref(false);
</script>

<template>
    <AuthLayout :title="content.title" :description="content.description" wide>
        <Head title="Configurer l'authentification à deux facteurs" />

        <Stepper :model-value="currentStep" linear class="flex w-full items-start justify-between gap-2" aria-label="Étapes de configuration">
            <StepperItem
                v-for="(item, index) in steps"
                :key="item.step"
                :step="index + 1"
                disabled
                class="relative flex flex-1 flex-col items-center gap-2 data-[disabled]:pointer-events-none"
            >
                <div
                    :class="[
                        'flex size-8 items-center justify-center rounded-full border text-sm font-medium',
                        index + 1 < currentStep && 'bg-primary text-primary-foreground border-primary',
                        index + 1 === currentStep && 'border-primary text-primary',
                        index + 1 > currentStep && 'text-muted-foreground',
                    ]"
                >
                    <Check v-if="index + 1 < currentStep" class="size-4" />
                    <span v-else>{{ index + 1 }}</span>
                </div>
                <StepperTitle :class="['text-xs', index + 1 === currentStep ? 'font-semibold' : 'text-muted-foreground']">
                    {{ item.title }}
                </StepperTitle>
                <StepperSeparator
                    v-if="index < steps.length - 1"
                    class="bg-muted group-data-[state=completed]:bg-primary absolute top-4 left-[calc(50%+1.25rem)] block h-0.5 w-[calc(100%-2.5rem)] shrink-0 rounded-full"
                />
            </StepperItem>
        </Stepper>

        <!-- Step 1: enable -->
        <div v-if="step === 'start'" class="space-y-6">
            <Alert>
                <ShieldCheck />
                <AlertTitle>Pourquoi ?</AlertTitle>
                <AlertDescription>
                    En plus de votre mot de passe, un code à 6 chiffres qui change toutes les 30 secondes vous sera demandé à chaque connexion.
                </AlertDescription>
            </Alert>
            <p class="text-muted-foreground text-sm">
                Vous aurez besoin d'une application compatible TOTP : une application d'authentification (Google Authenticator, Microsoft
                Authenticator, Aegis, …) ou un gestionnaire de mots de passe (Bitwarden, 1Password, Proton Pass, …).
            </p>
            <Button class="w-full" :disabled="enableForm.processing" data-test="enable-two-factor" @click="enable()">
                <LoaderCircle v-if="enableForm.processing" class="h-4 w-4 animate-spin" />
                Commencer la configuration
            </Button>
        </div>

        <!-- Step 2: scan or copy, then confirm -->
        <div v-else-if="step === 'scan'" class="space-y-6">
            <section class="space-y-3">
                <h2 class="text-sm font-medium">1. Scannez le QR code</h2>
                <div
                    v-if="qrCodeSvg"
                    class="mx-auto flex size-52 items-center justify-center rounded-lg border bg-white p-3 [&_svg]:size-full"
                    role="img"
                    aria-label="QR code de configuration de l'authentification à deux facteurs"
                    v-html="qrCodeSvg"
                />
            </section>

            <div class="flex items-center gap-3">
                <Separator class="flex-1" />
                <span class="text-muted-foreground text-xs uppercase">ou</span>
                <Separator class="flex-1" />
            </div>

            <section class="space-y-3">
                <h2 class="text-sm font-medium">Saisissez la clé secrète manuellement</h2>
                <TwoFactorSecretKey v-if="secretKey" :secret-key="secretKey" />
                <Alert>
                    <KeyRound />
                    <AlertTitle>Gestionnaire de mots de passe</AlertTitle>
                    <AlertDescription>
                        Bitwarden, 1Password ou Proton Pass demandent la clé en texte : copiez-la puis collez-la dans le champ « TOTP » / « Clé
                        d'authentification » de votre entrée pour ce site. Le compte est de type TOTP, 6 chiffres, 30 secondes.
                    </AlertDescription>
                </Alert>
                <Button v-if="otpauthUrl" type="button" variant="ghost" size="sm" @click="copyOtpauthUrl(otpauthUrl)">
                    <Check v-if="otpauthUrlCopied" class="text-green-600" />
                    <Copy v-else />
                    {{ otpauthUrlCopied ? 'Lien copié' : 'Copier le lien otpauth://' }}
                </Button>
            </section>

            <Separator />

            <form class="space-y-4" @submit.prevent="confirm">
                <h2 class="text-sm font-medium">2. Saisissez le code généré</h2>
                <div class="flex flex-col items-center gap-3">
                    <TwoFactorCodeInput
                        v-model="confirmForm.code"
                        :disabled="confirmForm.processing"
                        :invalid="!!confirmForm.errors.code"
                        @complete="confirm"
                    />
                    <InputError :message="confirmForm.errors.code" />
                </div>
                <Button type="submit" class="w-full" :disabled="confirmForm.processing || confirmForm.code.length < 6" data-test="confirm-two-factor">
                    <LoaderCircle v-if="confirmForm.processing" class="h-4 w-4 animate-spin" />
                    Vérifier et activer
                </Button>
            </form>

            <p class="text-muted-foreground flex items-start gap-2 text-xs">
                <Info class="mt-0.5 size-3.5 shrink-0" />
                <span>
                    Le code est refusé ? Vérifiez l'heure de votre téléphone, ou
                    <button
                        type="button"
                        class="text-foreground underline underline-offset-4"
                        :disabled="enableForm.processing"
                        @click="enable(true)"
                    >
                        générez une nouvelle clé</button
                    >.
                </span>
            </p>
        </div>

        <!-- Step 3: recovery codes -->
        <div v-else class="space-y-6">
            <Alert>
                <ShieldCheck />
                <AlertTitle>Authentification à deux facteurs activée</AlertTitle>
                <AlertDescription>
                    Chaque code ne peut être utilisé qu'une seule fois. Conservez-les dans un endroit sûr, par exemple votre gestionnaire de mots de
                    passe. Vous pourrez les régénérer depuis les paramètres « Sécurité ».
                </AlertDescription>
            </Alert>

            <TwoFactorRecoveryCodes v-if="recoveryCodes" :recovery-codes="recoveryCodes" />

            <Label for="saved-recovery-codes" class="flex items-center gap-3">
                <Checkbox id="saved-recovery-codes" v-model="hasSavedRecoveryCodes" />
                <span>J'ai sauvegardé mes codes de récupération</span>
            </Label>

            <Button class="w-full" :disabled="!hasSavedRecoveryCodes" data-test="finish-two-factor-setup" @click="router.visit(route('dashboard'))">
                Accéder au back-office
            </Button>
        </div>

        <div class="text-muted-foreground text-center text-sm">
            <TextLink :href="route('logout')" method="post" as="button">Se déconnecter</TextLink>
        </div>
    </AuthLayout>
</template>
