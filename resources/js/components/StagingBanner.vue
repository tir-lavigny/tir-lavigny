<script setup lang="ts">
import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';

const page = usePage<SharedData>();
const env = page.props.env;
</script>

<template>
    <Teleport to="body">
        <div
            v-if="env !== 'production'"
            class="pointer-events-none fixed top-0 right-0 left-0 z-[9999] bg-yellow-500 py-0.5 text-center text-[10px] font-bold text-black print:hidden"
        >
            {{ env === 'staging' ? 'STAGING' : 'DEV' }}
        </div>
    </Teleport>
</template>
