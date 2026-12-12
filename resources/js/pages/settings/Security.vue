<script setup lang="ts">
import AppAlertDialog from '@/components/AppAlertDialog.vue';
import HeadingSmall from '@/components/HeadingSmall.vue';
import ManagePasskeys from '@/components/ManagePasskeys.vue';
import TwoFactorRecoveryCodes from '@/components/TwoFactorRecoveryCodes.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { formatDate } from '@/lib/utils';
import { type BreadcrumbItem, type Passkey } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { Eye, EyeOff, LoaderCircle, LockKeyhole, RefreshCw, Smartphone } from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';

const props = defineProps<{
    twoFactorConfirmedAt: string | null;
    recoveryCodes?: string[];
    canManagePasskeys: boolean;
    passkeys: Passkey[];
}>();

const breadcrumbItems: BreadcrumbItem[] = [
    {
        title: 'Sécurité',
        href: route('security.edit'),
    },
];

const showRecoveryCodes = ref(false);
const loadingRecoveryCodes = ref(false);
const regenerating = ref(false);

const toggleRecoveryCodes = () => {
    if (showRecoveryCodes.value) {
        showRecoveryCodes.value = false;
        return;
    }

    if (props.recoveryCodes) {
        showRecoveryCodes.value = true;
        return;
    }

    router.reload({
        only: ['recoveryCodes'],
        onStart: () => (loadingRecoveryCodes.value = true),
        onFinish: () => (loadingRecoveryCodes.value = false),
        onSuccess: () => (showRecoveryCodes.value = true),
    });
};

const regenerateRecoveryCodes = () => {
    router.post(
        route('two-factor.regenerate-recovery-codes'),
        {},
        {
            preserveScroll: true,
            onStart: () => (regenerating.value = true),
            onFinish: () => (regenerating.value = false),
            onSuccess: () =>
                router.reload({
                    only: ['recoveryCodes'],
                    onSuccess: () => {
                        showRecoveryCodes.value = true;
                        toast.success('Nouveaux codes de récupération générés. Les anciens ne sont plus valables.');
                    },
                }),
        },
    );
};

const configureNewDevice = () => {
    router.delete(route('two-factor.disable'));
};
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbItems">
        <Head title="Sécurité" />

        <SettingsLayout>
            <div class="space-y-6">
                <HeadingSmall
                    title="Authentification à deux facteurs"
                    description="Un code à 6 chiffres généré par votre application d'authentification vous est demandé à chaque connexion."
                />

                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <Badge class="bg-green-600 text-white">Activée</Badge>
                    <span v-if="twoFactorConfirmedAt" class="text-muted-foreground"
                        >depuis le {{ formatDate(twoFactorConfirmedAt, 'DD.MM.YYYY') }}</span
                    >
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle class="flex items-center gap-2"><LockKeyhole class="size-4" /> Codes de récupération</CardTitle>
                        <CardDescription>
                            Ils vous permettent de vous connecter si vous perdez votre appareil. Chaque code n'est utilisable qu'une seule fois.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <div class="flex flex-wrap gap-2">
                            <Button variant="secondary" :disabled="loadingRecoveryCodes" @click="toggleRecoveryCodes">
                                <LoaderCircle v-if="loadingRecoveryCodes" class="animate-spin" />
                                <EyeOff v-else-if="showRecoveryCodes" />
                                <Eye v-else />
                                {{ showRecoveryCodes ? 'Masquer les codes' : 'Afficher les codes' }}
                            </Button>

                            <AppAlertDialog
                                title="Régénérer les codes de récupération ?"
                                description="Les codes actuels ne fonctionneront plus. Pensez à sauvegarder les nouveaux codes."
                                cancel-text="Annuler"
                            >
                                <template #trigger>
                                    <Button as="span" variant="outline" :disabled="regenerating">
                                        <RefreshCw />
                                        Régénérer
                                    </Button>
                                </template>
                                <template #action>
                                    <Button @click="regenerateRecoveryCodes">Régénérer</Button>
                                </template>
                            </AppAlertDialog>
                        </div>

                        <TwoFactorRecoveryCodes v-if="showRecoveryCodes && recoveryCodes" :recovery-codes="recoveryCodes" />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="flex items-center gap-2"><Smartphone class="size-4" /> Changer d'appareil</CardTitle>
                        <CardDescription>
                            Nouveau téléphone ou nouveau gestionnaire de mots de passe ? Reconfigurez l'authentification à deux facteurs : la
                            configuration actuelle et vos codes de récupération seront remplacés.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <AppAlertDialog
                            title="Configurer un nouvel appareil ?"
                            description="Votre configuration actuelle sera désactivée immédiatement. Vous devrez scanner un nouveau QR code avant de pouvoir continuer à utiliser le back-office."
                            cancel-text="Annuler"
                        >
                            <template #trigger>
                                <Button as="span" variant="outline">Configurer un nouvel appareil</Button>
                            </template>
                            <template #action>
                                <Button variant="destructive" @click="configureNewDevice">Continuer</Button>
                            </template>
                        </AppAlertDialog>
                    </CardContent>
                </Card>
            </div>

            <ManagePasskeys v-if="canManagePasskeys" :passkeys="passkeys" />
        </SettingsLayout>
    </AppLayout>
</template>
