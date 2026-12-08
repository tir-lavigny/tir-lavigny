<script setup lang="ts">
import type { Map as LeafletMap, Marker as LeafletMarker } from 'leaflet';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        latitude: number;
        longitude: number;
        title?: string;
        zoom?: number;
        height?: string;
        width?: string;
    }>(),
    {
        zoom: 15,
        height: '400px',
        width: '100%',
    },
);

const mapContainer = ref<HTMLDivElement | null>(null);
const effectiveZoom = computed(() => (!props.latitude || !props.longitude ? 1 : props.zoom));

let leaflet: typeof import('leaflet') | null = null;
let map: LeafletMap | null = null;
let marker: LeafletMarker | null = null;
let observer: IntersectionObserver | null = null;
let initialized = false;

const updateMap = () => {
    if (!leaflet || !map) {
        return;
    }

    map.setView([props.latitude, props.longitude], effectiveZoom.value);

    const popupContent = props.title
        ? `<div class="text-sm font-semibold text-gray-800">${props.title}</div>
           <a href="https://www.google.com/maps/dir/?api=1&destination=${props.latitude},${props.longitude}" target="_blank" class="text-blue-500 underline text-sm">Obtenir l'itinéraire</a>`
        : null;

    if (marker) {
        map.removeLayer(marker);
    }

    const customIcon = leaflet.icon({
        iconUrl: '/assets/marker-icon-2x.png',
        shadowUrl: '/assets/marker-shadow.png',
        iconSize: [25, 41],
        iconAnchor: [12, 41],
        popupAnchor: [1, -34],
        shadowSize: [41, 41],
    });

    marker = leaflet.marker([props.latitude, props.longitude], { icon: customIcon }).addTo(map);

    if (popupContent) {
        marker.bindPopup(leaflet.popup({ closeButton: true, autoClose: false, className: 'leaflet-popup' }).setContent(popupContent));

        if (props.title) {
            marker.openPopup();
        }
    }
};

const initMap = async () => {
    if (initialized || !mapContainer.value) {
        return;
    }

    initialized = true;

    const module = await import('leaflet');

    await import('leaflet/dist/leaflet.css');

    leaflet = module.default;
    map = leaflet.map(mapContainer.value).setView([props.latitude, props.longitude], effectiveZoom.value);

    leaflet
        .tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        })
        .addTo(map);

    updateMap();
};

const loadMap = () => {
    observer?.disconnect();
    void initMap();
};

onMounted(() => {
    if (!mapContainer.value) {
        return;
    }

    if (typeof IntersectionObserver === 'undefined') {
        loadMap();

        return;
    }

    observer = new IntersectionObserver(
        ([entry]) => {
            if (entry?.isIntersecting) {
                loadMap();
            }
        },
        { rootMargin: '300px' },
    );

    observer.observe(mapContainer.value);
});

onBeforeUnmount(() => {
    observer?.disconnect();
    map?.remove();
    map = null;
    marker = null;
    leaflet = null;
});

watch(() => [props.latitude, props.longitude, props.zoom, props.title], updateMap);
</script>

<template>
    <div class="z-0 rounded-lg" :style="{ height: height, width: width }" ref="mapContainer"></div>
</template>
