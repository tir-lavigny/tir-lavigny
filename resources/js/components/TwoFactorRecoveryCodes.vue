<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { recoveryCodesToText } from '@/lib/twoFactor';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { Check, Copy, Download } from '@lucide/vue';
import { useClipboard } from '@vueuse/core';
import { computed } from 'vue';

const props = defineProps<{
    recoveryCodes: string[];
}>();

const page = usePage<SharedData>();
const { copy, copied } = useClipboard({ legacy: true });

const recoveryCodesText = computed(() => recoveryCodesToText(page.props.name, props.recoveryCodes));

const download = () => {
    const url = URL.createObjectURL(new Blob([recoveryCodesText.value], { type: 'text/plain;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = 'codes-de-recuperation-2fa.txt';
    link.click();
    URL.revokeObjectURL(url);
};
</script>

<template>
    <div class="space-y-3">
        <ul class="bg-muted grid grid-cols-2 gap-x-6 gap-y-1 rounded-lg p-4 font-mono text-sm" data-test="two-factor-recovery-codes">
            <li v-for="code in recoveryCodes" :key="code">{{ code }}</li>
        </ul>
        <div class="flex flex-wrap gap-2">
            <Button type="button" variant="outline" size="sm" @click="copy(recoveryCodesText)">
                <Check v-if="copied" class="text-green-600" />
                <Copy v-else />
                {{ copied ? 'Copiés' : 'Copier' }}
            </Button>
            <Button type="button" variant="outline" size="sm" @click="download">
                <Download />
                Télécharger (.txt)
            </Button>
        </div>
    </div>
</template>
