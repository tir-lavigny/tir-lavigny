<script setup lang="ts">
import { InputGroup, InputGroupAddon, InputGroupButton, InputGroupInput } from '@/components/ui/input-group';
import { formatSecretKey } from '@/lib/twoFactor';
import { Check, Copy } from '@lucide/vue';
import { useClipboard } from '@vueuse/core';
import { computed } from 'vue';

const props = defineProps<{
    secretKey: string;
}>();

const { copy, copied } = useClipboard({ legacy: true });

const formattedSecretKey = computed(() => formatSecretKey(props.secretKey));
</script>

<template>
    <InputGroup>
        <InputGroupInput
            :model-value="formattedSecretKey"
            readonly
            aria-label="Clé secrète TOTP"
            class="font-mono tracking-wider"
            data-test="two-factor-secret-key"
            @focus="($event.target as HTMLInputElement).select()"
        />
        <InputGroupAddon align="inline-end">
            <InputGroupButton
                size="icon-xs"
                :aria-label="copied ? 'Clé copiée' : 'Copier la clé'"
                :title="copied ? 'Copiée' : 'Copier la clé'"
                data-test="copy-two-factor-secret-key"
                @click="copy(secretKey)"
            >
                <Check v-if="copied" class="text-green-600" />
                <Copy v-else />
            </InputGroupButton>
        </InputGroupAddon>
    </InputGroup>
</template>
