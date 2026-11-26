<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()

const modelValue = defineModel<string>()
</script>

<template>
  <textarea
    v-model="modelValue"
    :class="cn(
      'min-h-32 w-full min-w-0 resize-y border-2 border-input bg-paper-3 px-3 py-2 text-md text-foreground placeholder:text-muted-foreground hover:bg-background',
      'focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-ring',
      'aria-invalid:border-destructive',
      'disabled:cursor-not-allowed disabled:opacity-55',
      props.class,
    )"
  />
</template>
