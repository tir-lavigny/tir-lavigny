<script setup lang="ts">
import { computed } from 'vue';
import { CircleCheck, Info, OctagonX, TriangleAlert } from '@lucide/vue';

import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

type AlertVariant = 'info' | 'warning' | 'success' | 'destructive';

const props = withDefaults(
    defineProps<{
        variant?: AlertVariant;
    }>(),
    {
        variant: 'info',
    },
);

const icons = {
    info: Info,
    warning: TriangleAlert,
    success: CircleCheck,
    destructive: OctagonX,
};

const styles: Record<AlertVariant, string> = {
    info: 'border-blue-500 bg-blue-50 dark:bg-blue-950',
    warning: 'border-amber-500 bg-amber-50 dark:bg-amber-950',
    success: 'border-green-500 bg-green-50 dark:bg-green-950',
    destructive: '',
};

const alertVariant = computed(() => (props.variant === 'destructive' ? 'destructive' : 'default'));
</script>

<template>
    <Alert :variant="alertVariant" :class="styles[variant]">
        <component :is="icons[variant]" class="size-4" />

        <AlertTitle v-if="$slots.title">
            <slot name="title" />
        </AlertTitle>

        <AlertDescription>
            <slot name="description">
                <slot />
            </slot>
        </AlertDescription>
    </Alert>
</template>
