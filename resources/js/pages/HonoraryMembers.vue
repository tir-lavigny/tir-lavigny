<script setup lang="ts">
import AppBreadcrumbs from '@/components/AppBreadcrumbs.vue';
import { H1 } from '@/components/typography/headings';
import WebLayout from '@/layouts/WebLayout.vue';

interface HonoraryMember {
    name: string;
    year: number;
}

const honoraryPresident: HonoraryMember[] = [{ name: 'André Christen', year: 2026 }];

const honoraryMembers: HonoraryMember[] = [
    { name: 'Marcel Roullier', year: 2026 },
    { name: 'Jean-Paul Delapierre', year: 2026 },
];
</script>

<template>
    <WebLayout>
        <AppBreadcrumbs class="mt-16" />
        <section class="flex flex-col gap-8 pb-12">
            <H1>Membres d'honneur</H1>
            <div class="prose dark:prose-invert xl:prose-xl max-w-full">
                <p>La Société de tir de Lavigny honore les personnes qui se sont particulièrement engagées au service de la société.</p>
                <div class="md:grid md:grid-cols-2 md:gap-16">
                    <section>
                        <h2>Président d'honneur</h2>
                        <dl class="not-prose divide-sidebar-border/80 border-sidebar-border/80 divide-y border-y">
                            <div
                                v-for="president in honoraryPresident"
                                :key="president.name + president.year"
                                class="flex items-baseline justify-between gap-4 py-3"
                            >
                                <dt class="font-semibold">{{ president.name }}</dt>
                                <dd class="text-muted-foreground m-0 text-sm whitespace-nowrap">Nommé en {{ president.year }}</dd>
                            </div>
                        </dl>
                    </section>
                    <section>
                        <h2>Membres d'honneur</h2>
                        <dl class="not-prose divide-sidebar-border/80 border-sidebar-border/80 divide-y border-y">
                            <div
                                v-for="member in honoraryMembers"
                                :key="member.name + member.year"
                                class="flex items-baseline justify-between gap-4 py-3"
                            >
                                <dt class="font-semibold">{{ member.name }}</dt>
                                <dd class="text-muted-foreground m-0 text-sm whitespace-nowrap">Nommé en {{ member.year }}</dd>
                            </div>
                        </dl>
                    </section>
                </div>
            </div>
        </section>
    </WebLayout>
</template>
