<script setup lang="ts">
import { Check, Minus, TriangleAlert } from '@lucide/vue';

defineProps<{
    matches: boolean | null;
}>();
</script>

<template>
    <span
        v-if="matches === false"
        class="inline-flex items-center gap-2 bg-accent-2 px-2 py-1 font-extrabold text-ink"
    >
        <TriangleAlert class="size-4" aria-hidden="true" />
        Mismatch
    </span>
    <span
        v-else-if="matches"
        class="inline-flex items-center gap-2 text-paper-muted"
    >
        <Check class="size-4" aria-hidden="true" />
        Match
    </span>
    <span v-else class="inline-flex items-center gap-2 text-paper-muted">
        <Minus class="size-4" aria-hidden="true" />
        Not compared
    </span>
</template>
