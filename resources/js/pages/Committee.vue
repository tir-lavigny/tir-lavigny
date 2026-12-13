<script setup lang="ts">
import AppBreadcrumbs from '@/components/AppBreadcrumbs.vue';
import AppHeroSection from '@/components/AppHeroSection.vue';
import { Large, Muted, P } from '@/components/typography/texts';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { getInitials } from '@/composables/useInitials';
import WebLayout from '@/layouts/WebLayout.vue';
import { contactHref } from '@/lib/utils';
import { Mail } from '@lucide/vue';

interface CommitteeMember {
    name: string;
    role: string;
}

const committeeMembers: CommitteeMember[] = [
    { name: 'Emilie Thévoz', role: 'Présidente' },
    { name: 'Daniel Vaney', role: 'Vice-président et moniteur de tir principal' },
    { name: 'Jérémie Zurflüh', role: 'Secrétaire et webmaster' },
    { name: 'Benoît Croset', role: 'Caissier' },
    { name: 'Baptiste Limat', role: 'Buvette' },
];
</script>

<template>
    <WebLayout>
        <AppHeroSection title="Comité" image="/images/hero.webp">
            <template #description>
                <Large>Au service des membres et du bon fonctionnement de la société.</Large>
            </template>
        </AppHeroSection>
        <AppBreadcrumbs class="mt-96 pt-6" />
        <section class="flex flex-col gap-8 pb-12">
            <div>
                <P>
                    Le comité de la Société de tir de Lavigny s'occupe de la vie de la société : organisation des tirs militaires et du tir fédéral en
                    campagne, séances de tir du jeudi, accueil et initiation des nouveaux tireurs.
                </P>
                <P>
                    Chaque membre du comité a son rôle. Pour toute question, le plus simple est d'écrire à la société, qui transmettra à la bonne
                    personne.
                </P>
            </div>

            <ul class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <li v-for="member in committeeMembers" :key="member.name" class="flex items-center gap-4">
                    <Avatar aria-hidden="true" class="size-12 shrink-0 rounded-full">
                        <AvatarFallback class="bg-neutral-200 font-semibold text-black dark:bg-neutral-700 dark:text-white">
                            {{ getInitials(member.name) }}
                        </AvatarFallback>
                    </Avatar>
                    <div>
                        <p class="font-semibold">{{ member.name }}</p>
                        <Muted>{{ member.role }}</Muted>
                    </div>
                </li>
            </ul>

            <div class="flex flex-col items-start gap-2">
                <Muted>Pour contacter le comité, utilisez l'adresse de contact de la société.</Muted>
                <Button as-child variant="default" size="lg">
                    <a :href="contactHref" class="flex items-center"> <Mail class="mr-2 h-4 w-4" /> Écrire à la société </a>
                </Button>
            </div>
        </section>
    </WebLayout>
</template>
