<script setup lang="ts">
import AppAlertDialog from '@/components/AppAlertDialog.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { type Passkey } from '@/types';
import { KeyRound, Trash2 } from '@lucide/vue';

defineProps<{
    passkey: Passkey;
}>();

const emit = defineEmits<{
    remove: [id: number];
}>();
</script>

<template>
    <div class="flex items-center justify-between gap-4 border-b p-4 last:border-b-0">
        <div class="flex items-center gap-4">
            <div class="bg-muted flex size-10 shrink-0 items-center justify-center rounded-xl">
                <KeyRound class="text-muted-foreground size-5" />
            </div>
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="font-medium">{{ passkey.name }}</p>
                    <Badge v-if="passkey.authenticator" variant="secondary">{{ passkey.authenticator }}</Badge>
                </div>
                <p class="text-muted-foreground text-sm">
                    Ajoutée {{ passkey.created_at_diff }}
                    <template v-if="passkey.last_used_at_diff"> · utilisée {{ passkey.last_used_at_diff }}</template>
                </p>
            </div>
        </div>

        <AppAlertDialog
            title="Supprimer la clé d'accès ?"
            :description="`Vous ne pourrez plus vous connecter avec la clé d'accès « ${passkey.name} ».`"
            cancel-text="Annuler"
        >
            <template #trigger>
                <Button as="span" variant="ghost" size="icon" class="text-destructive hover:text-destructive" aria-label="Supprimer la clé d'accès">
                    <Trash2 />
                </Button>
            </template>
            <template #action>
                <Button variant="destructive" @click="emit('remove', passkey.id)">Supprimer</Button>
            </template>
        </AppAlertDialog>
    </div>
</template>
