<script setup lang="ts">
import GuideNavigation from '@/components/guide/GuideNavigation.vue';
import GuideSearchTrigger from '@/components/guide/GuideSearchTrigger.vue';
import { P } from '@/components/typography/texts';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import type { GuideDocumentSummary } from '@/types';
import { Link } from '@inertiajs/vue3';

defineProps<{
    documents: GuideDocumentSummary[];
    root: GuideDocumentSummary | null;
    currentSlug: string;
}>();
</script>

<template>
    <nav aria-label="Sommaire du guide" class="text-sm">
        <GuideSearchTrigger class="mb-4" />

        <P class="text-muted-foreground mb-2 px-3 text-xs font-semibold tracking-wide uppercase">Sommaire</P>

        <Separator class="mb-2" />

        <Button
            v-if="root"
            as-child
            variant="ghost"
            class="h-auto w-full justify-start px-3 py-2 text-left whitespace-normal"
            :class="currentSlug === '' ? 'bg-muted text-foreground font-medium' : 'text-muted-foreground'"
        >
            <Link :href="`${route('guide.show')}#guide-content`">{{ root.title }}</Link>
        </Button>

        <GuideNavigation class="mt-4" :documents="documents" :current-slug="currentSlug" />
    </nav>
</template>
