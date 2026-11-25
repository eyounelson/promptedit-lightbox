<script setup lang="ts">
defineProps<{
    title: string;
    description?: string;
}>();
</script>

<template>
    <header class="flex flex-col gap-3">
        <h1 class="text-2xl">{{ title }}</h1>
        <p v-if="description" class="text-muted">{{ description }}</p>
    </header>
</template>
