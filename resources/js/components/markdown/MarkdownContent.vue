<script setup lang="ts">
import { Markdown, type NodeTransform } from '@comark/vue';

import { Muted } from '@/components/typography/texts';
import { Spinner } from '@/components/ui/spinner';
import { toAsciiSlug } from '@/lib/headings';
import MarkdownAlert from './MarkdownAlert.vue';
import MarkdownButton from './MarkdownButton.vue';
import MarkdownCard from './MarkdownCard.vue';
import MarkdownContactButton from './MarkdownContactButton.vue';
import MarkdownFigure from './MarkdownFigure.vue';
import MarkdownLink from './MarkdownLink.vue';
import MarkdownTable from './MarkdownTable.vue';

defineProps<{
    content: string;
}>();

const components = {
    a: MarkdownLink,
    alert: MarkdownAlert,
    button: MarkdownButton,
    card: MarkdownCard,
    'contact-button': MarkdownContactButton,
    figure: MarkdownFigure,
    table: MarkdownTable,
};

const transformNode: NodeTransform = ({ tag, props }) => {
    if (!/^h[1-6]$/.test(tag) || typeof props.id !== 'string') {
        return;
    }

    return { props: { ...props, id: toAsciiSlug(props.id) } };
};
</script>

<template>
    <article class="prose dark:prose-invert max-w-none [&_.comark-content>:first-child]:mt-0 [&_h2]:scroll-mt-20 [&_h3]:scroll-mt-20">
        <Suspense>
            <Markdown :components="components" :transform-node="transformNode">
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
