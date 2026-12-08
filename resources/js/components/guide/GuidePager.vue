<script setup lang="ts">
import { ArrowLeft, ArrowRight, ArrowUp } from '@lucide/vue';

import { Button } from '@/components/ui/button';
import type { GuideDocumentSummary } from '@/types';
import { Link } from '@inertiajs/vue3';

defineProps<{
    previous: GuideDocumentSummary | null;
    next: GuideDocumentSummary | null;
}>();

const hrefFor = (slug: string): string => {
    const url = slug === '' ? route('guide.show') : route('guide.show', { path: slug });

    return `${url}#guide-content`;
};

function scrollToTop(): void {
    window.scrollTo({
        top: 0,
        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
    });
}
</script>

<template>
    <nav
        v-if="previous || next"
        aria-label="Navigation dans le guide"
        class="border-border mt-12 flex flex-col gap-4 border-t pt-6 sm:grid sm:grid-cols-3 sm:items-center"
    >
        <Button v-if="previous" as-child variant="outline" class="h-auto justify-start py-2 text-left whitespace-normal sm:justify-self-start">
            <Link :href="hrefFor(previous.slug)" class="flex items-center gap-3">
                <ArrowLeft class="size-4 shrink-0" />

                <span class="flex flex-col">
                    <span class="text-muted-foreground text-xs">Précédent</span>
                    <span>{{ previous.title }}</span>
                </span>
            </Link>
        </Button>

        <span v-else class="hidden sm:block"></span>

        <Button variant="ghost" class="justify-self-center" @click="scrollToTop">
            <ArrowUp class="size-4" />
            Haut de page
        </Button>

        <Button v-if="next" as-child variant="outline" class="h-auto justify-end py-2 text-right whitespace-normal sm:justify-self-end">
            <Link :href="hrefFor(next.slug)" class="flex items-center gap-3">
                <span class="flex flex-col items-end">
                    <span class="text-muted-foreground text-xs">Suivant</span>
                    <span>{{ next.title }}</span>
                </span>

                <ArrowRight class="size-4 shrink-0" />
            </Link>
        </Button>

        <span v-else class="hidden sm:block"></span>
    </nav>
</template>
