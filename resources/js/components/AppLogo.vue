<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';

const name = usePage().props.name;
</script>

<template>
    <span class="font-extrabold tracking-display">{{ name }}</span>
</template>
