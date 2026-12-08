<script setup lang="ts">
defineOptions({
    inheritAttrs: false,
});
</script>

<template>
    <img src="/images/logo.webp" alt="" width="256" height="324" loading="eager" decoding="async" class="object-contain" v-bind="$attrs" />
</template>
