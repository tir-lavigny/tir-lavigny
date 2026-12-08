<script setup lang="ts">
import { computed, ref } from 'vue';
import { ChevronDown, FileQuestion, ListTree, Menu } from '@lucide/vue';

import AppBreadcrumbs from '@/components/AppBreadcrumbs.vue';
import AppHeroSection from '@/components/AppHeroSection.vue';
import GuidePager from '@/components/guide/GuidePager.vue';
import GuideSearchDialog from '@/components/guide/GuideSearchDialog.vue';
import GuideSearchTrigger from '@/components/guide/GuideSearchTrigger.vue';
import GuideSidebar from '@/components/guide/GuideSidebar.vue';
import GuideToc from '@/components/guide/GuideToc.vue';
import MarkdownContent from '@/components/markdown/MarkdownContent.vue';
import { P, Small } from '@/components/typography/texts';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from '@/components/ui/empty';
import { ScrollArea } from '@/components/ui/scroll-area';
import { Sheet, SheetContent, SheetDescription, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import WebLayout from '@/layouts/WebLayout.vue';
import { formatDate } from '@/lib/utils';
import { getDocument } from '@/contents/newcomers/index';
import type { GuideDocumentSummary } from '@/types';
import { Link } from '@inertiajs/vue3';

const props = defineProps<{
    path: string;
    document: GuideDocumentSummary | null;
    documents: GuideDocumentSummary[];
    root: GuideDocumentSummary | null;
    previous: GuideDocumentSummary | null;
    next: GuideDocumentSummary | null;
}>();

const content = computed(() => getDocument(props.path)?.content ?? '');
const heroTitle = computed(() => props.document?.title ?? props.root?.title ?? 'Guide du nouveau tireur');
const mobileNavOpen = ref(false);
</script>

<template>
    <WebLayout>
        <AppHeroSection :title="heroTitle" image="/images/hero.webp" class="print:hidden">
            <template v-if="document?.description || document?.updated_at" #description>
                <P v-if="document?.description">{{ document.description }}</P>

                <Small v-if="document?.updated_at" class="mt-1 block text-white/80">
                    Mis à jour le {{ formatDate(document.updated_at, 'DD MMMM YYYY') }}
                </Small>
            </template>
        </AppHeroSection>
        <AppBreadcrumbs class="mt-96 pt-6 print:hidden" />

        <section
            id="guide-content"
            class="grid scroll-mt-20 gap-10 pb-12 lg:grid-cols-[240px_minmax(0,1fr)] xl:grid-cols-[240px_minmax(0,1fr)_220px]"
        >
            <aside class="hidden lg:block print:hidden">
                <div class="sticky top-20 max-h-[calc(100vh-6rem)] overflow-y-auto">
                    <GuideSidebar :documents="documents" :root="root" :current-slug="path" />
                </div>
            </aside>

            <div class="min-w-0">
                <div class="mb-6 flex gap-2 lg:hidden print:hidden">
                    <Sheet v-model:open="mobileNavOpen">
                        <SheetTrigger :as-child="true">
                            <Button variant="outline" class="flex-1 justify-start">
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

                    <GuideSearchTrigger compact />
                </div>

                <Collapsible v-if="content" v-slot="{ open }" class="mb-8 xl:hidden print:hidden">
                    <CollapsibleTrigger as-child>
                        <Button variant="outline" class="w-full justify-between">
                            <span class="flex items-center gap-2">
                                <ListTree class="size-4" />
                                Sur cette page
                            </span>

                            <ChevronDown class="size-4 transition-transform" :class="{ 'rotate-180': open }" />
                        </Button>
                    </CollapsibleTrigger>

                    <CollapsibleContent>
                        <GuideToc :content="content" :show-title="false" class="mt-3" />
                    </CollapsibleContent>
                </Collapsible>

                <template v-if="document && content">
                    <MarkdownContent :content="content" />
                    <GuidePager :previous="previous" :next="next" class="print:hidden" />
                </template>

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

            <aside class="hidden xl:block print:hidden">
                <div class="sticky top-20 max-h-[calc(100vh-6rem)] overflow-y-auto">
                    <GuideToc v-if="content" :content="content" />
                </div>
            </aside>
        </section>

        <GuideSearchDialog />
    </WebLayout>
</template>
