<script setup lang="ts">
import { H3 } from '@/components/typography/headings';
import { formatDate } from '@/lib/utils';
import type { AuditLogEntry } from '@/types';

defineProps<{
    logs: AuditLogEntry[];
}>();
</script>

<template>
    <div v-if="logs.length" class="border-sidebar-border/70 dark:border-sidebar-border mx-4 my-4 rounded-xl border p-4">
        <H3>Historique</H3>
        <ul class="mt-4 space-y-3 text-sm">
            <li v-for="log in logs" :key="log.id" class="flex flex-col gap-1">
                <span class="font-medium">{{ log.action_label }}</span>
                <span v-for="change in log.changes" :key="change.label" class="break-words">
                    {{ change.label }} : <span class="text-muted-foreground line-through">{{ change.old }}</span> → {{ change.new }}
                </span>
                <span class="text-muted-foreground text-xs">
                    {{ formatDate(log.created_at, 'DD.MM.YYYY HH:mm') }}
                    <template v-if="log.user_name">· {{ log.user_name }}</template>
                </span>
            </li>
        </ul>
    </div>
</template>
