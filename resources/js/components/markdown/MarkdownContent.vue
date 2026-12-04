<script setup lang="ts">
import { Markdown } from '@comark/vue';

import { Muted } from '@/components/typography/texts';
import { Spinner } from '@/components/ui/spinner';
import MarkdownAlert from './MarkdownAlert.vue';
import MarkdownButton from './MarkdownButton.vue';
import MarkdownCard from './MarkdownCard.vue';
import MarkdownLink from './MarkdownLink.vue';

defineProps<{
    content: string;
}>();

const components = {
    a: MarkdownLink,
    alert: MarkdownAlert,
    button: MarkdownButton,
    card: MarkdownCard,
};
</script>

<template>
    <article class="prose dark:prose-invert max-w-none [&_.comark-content>:first-child]:mt-0">
        <Suspense>
            <Markdown :components="components">
                {{ content }}
            </Markdown>

            <template #fallback>
                <Muted class="flex items-center gap-2">
                    <Spinner />
                    Chargement du contenu…
                </Muted>
            </template>
        </Suspense>
    </article>
</template>
