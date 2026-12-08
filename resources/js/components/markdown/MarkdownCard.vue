<script setup lang="ts">
import { Card, CardAction, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
</script>

<template>
    <Card class="my-6">
        <CardHeader v-if="$slots.title || $slots.description || $slots.action" class="[&_h3]:my-0 [&_p]:my-0">
            <CardTitle v-if="$slots.title">
                <slot name="title" />
            </CardTitle>

            <CardDescription v-if="$slots.description">
                <slot name="description" />
            </CardDescription>

            <CardAction v-if="$slots.action">
                <slot name="action" />
            </CardAction>
        </CardHeader>

        <CardContent>
            <slot />
        </CardContent>

        <CardFooter v-if="$slots.footer" class="[&_p]:my-0">
            <slot name="footer" />
        </CardFooter>
    </Card>
</template>
