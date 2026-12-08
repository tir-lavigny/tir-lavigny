<script setup lang="ts">
import { Mail } from '@lucide/vue';

import { Button } from '@/components/ui/button';
import { contactHref } from '@/lib/utils';
</script>

<template>
    <span class="not-prose my-4 inline-flex">
        <Button as-child variant="outline">
            <a :href="contactHref">
                <Mail class="size-4" />
                <slot>Contacter la société par e-mail</slot>
            </a>
        </Button>
    </span>
</template>
