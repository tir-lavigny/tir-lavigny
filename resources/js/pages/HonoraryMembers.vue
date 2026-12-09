<script setup lang="ts">
import AppBreadcrumbs from '@/components/AppBreadcrumbs.vue';
import AppHeroSection from '@/components/AppHeroSection.vue';
import { H2 } from '@/components/typography/headings';
import { Large, P } from '@/components/typography/texts';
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
        <AppHeroSection title="Membres d'honneur" image="/images/hero.webp">
            <template #description>
                <Large>Les personnes distinguées par la société&nbsp;!</Large>
            </template>
        </AppHeroSection>
        <AppBreadcrumbs class="mt-96 pt-6" />
        <section class="flex flex-col gap-8 pb-12">
            <P>La Société de tir de Lavigny honore les personnes qui se sont particulièrement engagées au service de la société.</P>

            <div class="grid grid-cols-1 gap-8 md:grid-cols-2 md:gap-12">
                <section class="flex flex-col gap-4">
                    <H2>Président d'honneur</H2>
                    <dl class="flex flex-col divide-y">
                        <div
                            v-for="president in honoraryPresident"
                            :key="president.name + president.year"
                            class="flex items-baseline justify-between gap-4 py-4"
                        >
                            <dt class="font-semibold">{{ president.name }}</dt>
                            <dd class="text-muted-foreground m-0 text-sm whitespace-nowrap">Nommé en {{ president.year }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="flex flex-col gap-4">
                    <H2>Membres d'honneur</H2>
                    <dl class="flex flex-col divide-y">
                        <div
                            v-for="member in honoraryMembers"
                            :key="member.name + member.year"
                            class="flex items-baseline justify-between gap-4 py-4"
                        >
                            <dt class="font-semibold">{{ member.name }}</dt>
                            <dd class="text-muted-foreground m-0 text-sm whitespace-nowrap">Nommé en {{ member.year }}</dd>
                        </div>
                    </dl>
                </section>
            </div>
        </section>
    </WebLayout>
</template>
