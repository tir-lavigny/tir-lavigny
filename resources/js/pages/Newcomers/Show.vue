<script setup lang="ts">
import { computed, ref } from 'vue';
import { FileQuestion, Menu } from '@lucide/vue';

import AppBreadcrumbs from '@/components/AppBreadcrumbs.vue';
import AppHeroSection from '@/components/AppHeroSection.vue';
import GuideSidebar from '@/components/guide/GuideSidebar.vue';
import MarkdownContent from '@/components/markdown/MarkdownContent.vue';
import { P } from '@/components/typography/texts';
import { Button } from '@/components/ui/button';
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from '@/components/ui/empty';
import { ScrollArea } from '@/components/ui/scroll-area';
import { Sheet, SheetContent, SheetDescription, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import WebLayout from '@/layouts/WebLayout.vue';
import { getDocument } from '@/contents/newcomers/index';
import type { GuideDocumentSummary } from '@/types';
import { Link } from '@inertiajs/vue3';

const props = defineProps<{
    path: string;
    document: GuideDocumentSummary | null;
    documents: GuideDocumentSummary[];
    root: GuideDocumentSummary | null;
}>();

const content = computed(() => getDocument(props.path)?.content ?? '');
const heroTitle = computed(() => props.document?.title ?? props.root?.title ?? 'Guide du nouveau tireur');
const mobileNavOpen = ref(false);
</script>

<template>
    <WebLayout>
        <AppHeroSection :title="heroTitle" image="/images/hero.webp">
            <template v-if="document?.description" #description>
                <P>{{ document.description }}</P>
            </template>
        </AppHeroSection>
        <AppBreadcrumbs class="mt-96 pt-6" />

        <section id="guide-content" class="grid scroll-mt-20 gap-10 pb-12 lg:grid-cols-[260px_minmax(0,1fr)]">
            <aside class="hidden lg:block">
                <div class="sticky top-20 max-h-[calc(100vh-6rem)] overflow-y-auto">
                    <GuideSidebar :documents="documents" :root="root" :current-slug="path" />
                </div>
            </aside>

            <div class="min-w-0">
                <Sheet v-model:open="mobileNavOpen">
                    <SheetTrigger :as-child="true">
                        <Button variant="outline" class="mb-6 w-full justify-start lg:hidden">
                            <Menu class="mr-2 h-4 w-4" />
                            Sommaire du guide
                        </Button>
                    </SheetTrigger>
                    <SheetContent side="left" class="w-[300px] p-6">
                        <SheetTitle class="sr-only">Sommaire du guide</SheetTitle>
                        <SheetDescription class="sr-only">Navigation dans le guide du nouveau tireur</SheetDescription>
                        <ScrollArea class="mt-8 h-[calc(100vh-8rem)]" @click="mobileNavOpen = false">
                            <GuideSidebar :documents="documents" :root="root" :current-slug="path" />
                        </ScrollArea>
                    </SheetContent>
                </Sheet>

                <MarkdownContent v-if="document && content" :content="content" />

                <Empty v-else-if="!document" class="border">
                    <EmptyHeader>
                        <EmptyMedia variant="icon">
                            <FileQuestion />
                        </EmptyMedia>
                        <EmptyTitle>Document introuvable</EmptyTitle>
                        <EmptyDescription>Ce document du guide n'existe pas ou a été déplacé.</EmptyDescription>
                    </EmptyHeader>
                    <EmptyContent>
                        <Button as-child variant="outline">
                            <Link :href="route('guide.show')">Retour au guide</Link>
                        </Button>
                    </EmptyContent>
                </Empty>

                <Empty v-else class="border">
                    <EmptyHeader>
                        <EmptyMedia variant="icon">
                            <FileQuestion />
                        </EmptyMedia>
                        <EmptyTitle>Contenu indisponible</EmptyTitle>
                        <EmptyDescription>Le contenu de ce document n'a pas pu être chargé.</EmptyDescription>
                    </EmptyHeader>
                    <EmptyContent>
                        <Button as-child variant="outline">
                            <Link :href="route('guide.show')">Retour au guide</Link>
                        </Button>
                    </EmptyContent>
                </Empty>
            </div>
        </section>
    </WebLayout>
</template>
