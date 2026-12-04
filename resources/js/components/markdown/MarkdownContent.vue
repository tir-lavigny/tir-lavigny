<script setup lang="ts">
import { Markdown } from '@comark/vue';

import { Muted } from '@/components/typography/texts';
import { Spinner } from '@/components/ui/spinner';
import Callout from './Callout.vue';

defineProps<{
    content: string;
}>();

const components = {
    callout: Callout,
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
