<script setup lang="ts">
import type { Money } from '@/types';

defineProps<{
    amount: Money;
}>();
</script>

<template>
    <span :title="`$${amount.exact}`">{{ amount.display }}</span>
</template>
