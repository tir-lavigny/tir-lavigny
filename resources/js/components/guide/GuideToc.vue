<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

import { P } from '@/components/typography/texts';
import { Separator } from '@/components/ui/separator';
import { extractHeadings, type TocHeading } from '@/lib/headings';

const props = withDefaults(
    defineProps<{
        content: string;
        showTitle?: boolean;
    }>(),
    {
        showTitle: true,
    },
);

const headings = ref<TocHeading[]>([]);
const activeId = ref<string | null>(null);
let observer: IntersectionObserver | null = null;

watch(
    () => props.content,
    async (content) => {
        observer?.disconnect();
        activeId.value = null;
        headings.value = extractHeadings(content);

        if (headings.value.length > 0) {
            await nextTick();
            observeHeadings();
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => observer?.disconnect());

function observeHeadings(): void {
    if (typeof IntersectionObserver === 'undefined' || headings.value.length === 0) {
        return;
    }

    const elements = headings.value
        .map((heading) => document.getElementById(heading.id))
        .filter((element): element is HTMLElement => element !== null);

    observer = new IntersectionObserver(
        (entries) => {
            const visible = entries
                .filter((entry) => entry.isIntersecting)
                .sort((left, right) => left.boundingClientRect.top - right.boundingClientRect.top);

            if (visible[0]) {
                activeId.value = visible[0].target.id;
            }
        },
        { rootMargin: '-80px 0px -70% 0px' },
    );

    elements.forEach((element) => observer?.observe(element));
}
</script>

<template>
    <nav v-if="headings.length" aria-label="Sur cette page" class="text-sm">
        <template v-if="showTitle">
            <P class="text-muted-foreground mb-2 px-3 text-xs font-semibold tracking-wide uppercase">Sur cette page</P>

            <Separator class="mb-2" />
        </template>

        <ul class="space-y-1">
            <li v-for="heading in headings" :key="heading.id">
                <a
                    :href="`#${heading.id}`"
                    class="block rounded-md py-1 pr-2 transition-colors"
                    :class="[
                        heading.depth === 3 ? 'pl-6 text-xs' : 'pl-3',
                        activeId === heading.id ? 'bg-muted text-foreground font-medium' : 'text-muted-foreground hover:text-foreground',
                    ]"
                    :aria-current="activeId === heading.id ? 'location' : undefined"
                    @click="activeId = heading.id"
                >
                    {{ heading.text }}
                </a>
            </li>
        </ul>
    </nav>
</template>
