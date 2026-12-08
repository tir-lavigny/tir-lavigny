<script setup lang="ts">
import { Button } from '@/components/ui/button';
import type { GuideDocumentSummary } from '@/types';
import { Link } from '@inertiajs/vue3';

defineProps<{
    documents: GuideDocumentSummary[];
    currentSlug: string;
}>();

const hrefFor = (slug: string): string => {
    const url = slug === '' ? route('guide.show') : route('guide.show', { path: slug });

    return `${url}#guide-content`;
};
</script>

<template>
    <ul class="space-y-1">
        <li v-for="document in documents" :key="document.slug">
            <Button
                as-child
                variant="ghost"
                class="h-auto w-full justify-start px-3 py-2 text-left whitespace-normal"
                :class="document.slug === currentSlug ? 'bg-muted text-foreground font-medium' : 'text-muted-foreground'"
            >
                <Link :href="hrefFor(document.slug)">{{ document.title }}</Link>
            </Button>

            <GuideNavigation
                v-if="document.children?.length"
                class="border-border mt-1 ml-3 space-y-1 border-l pl-3"
                :documents="document.children"
                :current-slug="currentSlug"
            />
        </li>
    </ul>
</template>
