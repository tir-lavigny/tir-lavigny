<script setup lang="ts">
import AppBreadcrumbs from '@/components/AppBreadcrumbs.vue';
import AppHeroSection from '@/components/AppHeroSection.vue';
import ResponsiveImage from '@/components/ResponsiveImage.vue';
import TextLink from '@/components/TextLink.vue';
import { H2 } from '@/components/typography/headings';
import { OrderedList, P } from '@/components/typography/texts';
import WebLayout from '@/layouts/WebLayout.vue';
import { contactHref } from '@/lib/utils';
import { Event } from '@/types';
import AppNextDatesPanel from '@/components/AppNextDatesPanel.vue';

defineProps<{
    events: Event[];
}>();
</script>

<template>
    <WebLayout>
        <AppHeroSection title="Tir fédéral en campagne" image="/images/hero.webp"></AppHeroSection>
        <AppBreadcrumbs class="mt-96 pt-6" />
        <section class="gap-8 pb-12">
            <div class="grid grid-cols-1 gap-8 md:grid-cols-3">
                <div class="flex flex-col gap-4 md:col-span-2">
                    <div class="text-pretty">
                        <H2>Venez participer au tir fédéral en campagne</H2>
                        <P class="text-muted-foreground text-sm leading-none font-medium md:hidden">
                            Consultez les <TextLink href="#next-dates" class="text-primary decoration-primary!">prochaines dates</TextLink> pour
                            planifier votre tir.
                        </P>
                        <P>
                            Le tir fédéral est la plus grande fête de tir au monde. Pendant tout un week-end au mois de mai, l'une des plus anciennes
                            traditions de tir est célébrée dans une ambiance conviviale et sportive à l'échelle nationale. Une fête pour les tireurs
                            et tous ceux qui aiment le tir ou souhaitent s'y essayer.
                        </P>
                        <P>
                            Sont autorisés à participer les tireuses et tireurs qui atteignent l’âge de 10 ans au cours de l’année de la compétition
                            (principe de l’année de naissance).
                        </P>
                        <P>
                            Chaque année, le tir fédéral en campagne se déroule dans un stand différent. Plusieurs sociétés de la région se retrouvent
                            ensemble pour tirer, ce qui favorise la convivialité et les échanges entre tireurs. Il est donc tout à fait possible qu'un
                            tir en campagne ait lieu à Etoy, par exemple, tout en y participant sous les couleurs de la Société de tir de Lavigny.
                        </P>
                        <ResponsiveImage
                            src="/images/tirCampagne.webp"
                            alt="Tir fédéral en campagne"
                            sizes="(min-width: 1280px) 840px, (min-width: 768px) 66vw, 100vw"
                            class="mt-4 h-96 w-full rounded-lg object-cover object-center md:col-span-2 md:row-span-2"
                        />
                    </div>
                    <div class="text-pretty">
                        <H2>Programme</H2>
                        <P>
                            Les tirs sont organisés en trois séries de tir, chacune avec un temps imparti. Le tir est effectué à 300 mètres sur des
                            cibles B.
                        </P>
                        <div class="flex flex-col gap-2 lg:flex-row lg:gap-4">
                            <OrderedList data-testid="programme-list" class="mt-4">
                                <li>Six coups sont tirés en 6 minutes et affichés un par un.</li>
                                <li>
                                    Deux séries de trois coups chacune sont tirées en 60 secondes chacune. L'affichage a lieu après chaque série de
                                    trois coups.
                                </li>
                                <li>Six coups sont tirés en 60 secondes. L'affichage a lieu à la fin.</li>
                            </OrderedList>
                            <ResponsiveImage
                                src="/images/cibleB.webp"
                                alt="Cible B"
                                sizes="(min-width: 1024px) 400px, 100vw"
                                class="mt-4 h-96 w-full rounded-lg object-cover object-center md:col-span-2 md:row-span-2"
                            />
                        </div>
                    </div>
                    <div class="text-pretty">
                        <H2>Plus d'informations</H2>
                        <P>
                            Pour toute question concernant le tir fédéral en campagne, n'hésitez pas à nous contacter
                            <a :href="contactHref" class="text-primary decoration-primary! inline-flex min-h-6 items-center"> par mail. </a>
                        </P>
                    </div>
                </div>
                <AppNextDatesPanel :events="events" class="md:col-span-1" />
            </div>
        </section>
    </WebLayout>
</template>

<style scoped></style>
