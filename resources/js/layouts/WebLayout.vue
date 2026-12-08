<script setup lang="ts">
import { Toaster } from '@/components/ui/sonner';
import AppLayout from '@/layouts/web/AppHeaderLayout.vue';
</script>

<template>
    <Toaster position="top-center" />
    <AppLayout>
        <slot />
    </AppLayout>
</template>
