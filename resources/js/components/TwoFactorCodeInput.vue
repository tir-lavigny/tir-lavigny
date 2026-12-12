<script setup lang="ts">
import { InputOTP, InputOTPGroup, InputOTPSlot } from '@/components/ui/input-otp';
import { REGEXP_ONLY_DIGITS } from 'vue-input-otp';

defineProps<{
    disabled?: boolean;
    invalid?: boolean;
}>();

const code = defineModel<string>({ required: true });

const emit = defineEmits<{
    complete: [code: string];
}>();
</script>

<template>
    <InputOTP
        id="otp"
        v-model="code"
        :maxlength="6"
        :pattern="REGEXP_ONLY_DIGITS"
        :disabled="disabled"
        inputmode="numeric"
        autocomplete="one-time-code"
        aria-label="Code à 6 chiffres"
        autofocus
        @complete="emit('complete', $event)"
    >
        <InputOTPGroup>
            <InputOTPSlot v-for="index in 6" :key="index" :index="index - 1" :aria-invalid="invalid || undefined" />
        </InputOTPGroup>
    </InputOTP>
</template>
