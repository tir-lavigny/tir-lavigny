<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Link } from '@lucide/vue';
import { toast } from 'vue-sonner';

import { Button } from '@/components/ui/button';
import { currentHash, highlightAnchor } from '@/lib/anchor-highlight';

const props = defineProps<{
    id?: string;
    __node?: unknown[];
}>();

const LINKABLE_TAGS = ['h2', 'h3', 'h4'];

const tag = computed(() => (Array.isArray(props.__node) && typeof props.__node[0] === 'string' ? props.__node[0] : 'h2'));
const isLinkable = computed(() => Boolean(props.id) && LINKABLE_TAGS.includes(tag.value));

const heading = ref<HTMLElement | null>(null);

onMounted(() => {
    if (isLinkable.value && heading.value && currentHash() === props.id) {
        highlightAnchor(heading.value);
    }
});

async function copyLink(): Promise<void> {
    if (!props.id || !heading.value) {
        return;
    }

    const url = new URL(window.location.href);
    url.hash = props.id;

    try {
        await navigator.clipboard.writeText(url.toString());
        toast.success('Lien copié dans le presse-papiers !');
    } catch {
        toast.error('Erreur lors de la copie du lien.');

        return;
    }

    window.history.replaceState(window.history.state, '', url);
    highlightAnchor(heading.value);
}
</script>

<template>
    <component :is="tag" :id="id" ref="heading" :class="{ 'group relative': isLinkable }">
        <slot />
        <Button
            v-if="isLinkable"
            type="button"
            variant="ghost"
            size="icon"
            class="text-muted-foreground ml-1 size-7 align-middle opacity-0 transition-opacity group-hover:opacity-100 focus-visible:opacity-100 print:hidden"
            aria-label="Copier le lien vers cette section"
            title="Copier le lien vers cette section"
            data-test="copy-heading-link"
            @click="copyLink"
        >
            <Link />
        </Button>
    </component>
</template>
