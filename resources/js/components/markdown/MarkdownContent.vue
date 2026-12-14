<script setup lang="ts">
import { onBeforeUnmount, onMounted, useTemplateRef } from 'vue';
import { Markdown, type NodeTransform } from '@comark/vue';
import { router } from '@inertiajs/vue3';
import security from 'comark/plugins/security';

import { Muted } from '@/components/typography/texts';
import { Spinner } from '@/components/ui/spinner';
import { highlightCurrentHash } from '@/lib/anchor-highlight';
import { toAsciiSlug } from '@/lib/headings';
import MarkdownAlert from './MarkdownAlert.vue';
import MarkdownButton from './MarkdownButton.vue';
import MarkdownCard from './MarkdownCard.vue';
import MarkdownContactButton from './MarkdownContactButton.vue';
import MarkdownFigure from './MarkdownFigure.vue';
import MarkdownHeading from './MarkdownHeading.vue';
import MarkdownLink from './MarkdownLink.vue';
import MarkdownTable from './MarkdownTable.vue';

defineProps<{
    content: string;
}>();

const plugins = [
    security({
        blockedTags: ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'textarea', 'select', 'meta', 'link', 'base', 'svg'],
        allowedProtocols: ['http', 'https', 'mailto', 'tel'],
        allowDataImages: false,
    }),
];

const components = {
    a: MarkdownLink,
    alert: MarkdownAlert,
    button: MarkdownButton,
    card: MarkdownCard,
    'contact-button': MarkdownContactButton,
    figure: MarkdownFigure,
    h2: MarkdownHeading,
    h3: MarkdownHeading,
    h4: MarkdownHeading,
    table: MarkdownTable,
};

const transformNode: NodeTransform = ({ tag, props }) => {
    if (!/^h[1-6]$/.test(tag) || typeof props.id !== 'string') {
        return;
    }

    return { props: { ...props, id: toAsciiSlug(props.id) } };
};

const article = useTemplateRef<HTMLElement>('article');

function onHashChange(): void {
    if (article.value) {
        highlightCurrentHash(article.value);
    }
}

let removeNavigateListener: (() => void) | undefined;

onMounted(() => {
    window.addEventListener('hashchange', onHashChange);
    removeNavigateListener = router.on('navigate', onHashChange);
});

onBeforeUnmount(() => {
    window.removeEventListener('hashchange', onHashChange);
    removeNavigateListener?.();
});
</script>

<template>
    <article
        class="prose dark:prose-invert max-w-none [&_.comark-content>:first-child]:mt-0 [&_h2]:scroll-mt-20 [&_h3]:scroll-mt-20 [&_h4]:scroll-mt-20"
    >
        <Suspense>
            <Markdown :components="components" :plugins="plugins" :transform-node="transformNode">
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
