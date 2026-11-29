<script setup lang="ts">
import AppEventCard from '@/components/AppEventCard.vue';
import { H2 } from '@/components/typography/headings';
import { P } from '@/components/typography/texts';
import { Event } from '@/types';

defineProps<{
    events: Event[];
}>();

const now = new Date();
const currentYear = now.getFullYear();
const seasonEndDate = new Date(`${currentYear}-09-01`);
</script>

<template>
    <div class="md:sticky md:top-20 md:flex md:max-h-[calc(100vh-6rem)] md:flex-col md:self-start">
        <H2 id="next-dates" class="md:shrink-0">Prochaines dates</H2>
        <div data-testid="next-dates-list" class="mt-6 flex w-full flex-col gap-2 md:min-h-0 md:flex-1 md:overflow-y-auto">
            <div v-if="events.length" class="flex w-full flex-col gap-2">
                <AppEventCard v-for="event in events" :key="event.id" :event="event" :short="true" />
            </div>
            <template v-else>
                <P v-if="now.getTime() < seasonEndDate.getTime()" data-testid="no-dates-message"> Aucune date disponible pour le moment. </P>
                <P v-else data-testid="no-dates-season-message"> Plus aucune date pour la saison {{ currentYear }}. </P>
            </template>
        </div>
    </div>
</template>

<style scoped></style>
