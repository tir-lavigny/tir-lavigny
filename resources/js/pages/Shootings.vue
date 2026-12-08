<script setup lang="ts">
import AppBreadcrumbs from '@/components/AppBreadcrumbs.vue';
import AppHeroSection from '@/components/AppHeroSection.vue';
import ResponsiveImage from '@/components/ResponsiveImage.vue';
import TextLink from '@/components/TextLink.vue';
import { H2 } from '@/components/typography/headings';
import { List, P } from '@/components/typography/texts';
import WebLayout from '@/layouts/WebLayout.vue';
import { Event } from '@/types';
import AppNextDatesPanel from '@/components/AppNextDatesPanel.vue';

defineProps<{
    events: Event[];
}>();
</script>

<template>
    <WebLayout>
        <AppHeroSection title="Tirs militaires" image="/images/hero.webp"></AppHeroSection>
        <AppBreadcrumbs class="mt-96 pt-6" />
        <section class="gap-8 pb-12">
            <div class="grid grid-cols-1 gap-8 md:grid-cols-3">
                <div class="flex flex-col gap-4 md:col-span-2">
                    <div class="text-pretty">
                        <H2>Venez effectuer vos tirs obligatoires</H2>
                        <P class="text-muted-foreground text-sm leading-none font-medium md:hidden">
                            Consultez les <TextLink href="#next-dates" class="text-primary !decoration-primary">prochaines dates</TextLink> pour
                            planifier votre tir.
                        </P>
                        <P>
                            Notre société organise chaque année des séances de tir afin d'offrir la possibilité aux tireurs astreints et non
                            astreints, d'effectuer le programme obligatoire à 300 mètres au stand de Lavigny.
                        </P>
                        <P> Le tir est gratuit, sauf la munition d'exercice, CHF 0.50 par coup. </P>
                        <P class="font-bold"> Important: La munition non tirée, doit être rendue à la fin du tir. </P>
                        <ResponsiveImage
                            src="/images/tirMilitaire.webp"
                            alt="Tirs militaires"
                            sizes="(min-width: 1280px) 840px, (min-width: 768px) 66vw, 100vw"
                            class="mt-4 h-96 w-full rounded-lg object-cover object-center md:col-span-2 md:row-span-2"
                        />
                    </div>
                    <div class="text-pretty">
                        <H2>Programme</H2>
                        <P>
                            Les tirs obligatoires sont considérés comme réussis lorsque le militaire astreint au tir a obtenu un
                            <span class="font-bold">minimum de 42 points</span>
                            et n'a pas obtenu <span class="font-bold">plus de trois zéros</span>.
                        </P>
                        <P> Pour accomplir ses tirs obligatoires, il faut prendre avec soi&nbsp;: </P>
                        <List data-testid="required-items-list" class="mt-0">
                            <li>Le courrier de convocation avec les étiquettes autocollantes</li>
                            <li>Le livret de service</li>
                            <li>Le livret de tir ou le livret de performances militaire</li>
                            <li>La pièce d’identité officielle</li>
                            <li>L'arme de service personnelle avec la trousse de nettoyage</li>
                            <li>La protection d’ouïe personnelle</li>
                        </List>
                    </div>
                </div>
                <AppNextDatesPanel :events="events" class="md:col-span-1" />
            </div>
        </section>
    </WebLayout>
</template>

<style scoped></style>
