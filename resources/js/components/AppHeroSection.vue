<script setup lang="ts">
import ResponsiveImage from '@/components/ResponsiveImage.vue';
import { H1 } from './typography/headings';

defineProps<{
    title: string;
    image: string;
}>();
</script>

<template>
    <div class="absolute left-0 w-full overflow-hidden">
        <section class="relative flex h-96 w-full max-w-screen items-center justify-center overflow-hidden">
            <ResponsiveImage
                :src="image"
                alt=""
                sizes="100vw"
                loading="eager"
                fetchpriority="high"
                aria-hidden="true"
                class="absolute inset-0 h-full w-full object-cover object-center"
            />
            <div class="absolute inset-0 bg-black opacity-50"></div>
            <div class="relative z-10 mt-16 flex flex-col gap-8 px-4 text-center text-white 2xl:px-0">
                <H1 class="text-pretty">{{ title }}</H1>
                <slot name="description"></slot>
            </div>
        </section>
    </div>
</template>
