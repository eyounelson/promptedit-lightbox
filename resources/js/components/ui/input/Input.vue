<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { useVModel } from "@vueuse/core"
import { cn } from "@/lib/utils"

const props = defineProps<{
  defaultValue?: string | number
  modelValue?: string | number
  class?: HTMLAttributes["class"]
}>()

const emits = defineEmits<{
  (e: "update:modelValue", payload: string | number): void
}>()

const modelValue = useVModel(props, "modelValue", emits, {
  passive: true,
  defaultValue: props.defaultValue,
})
</script>

<template>
  <input
    v-model="modelValue"
    :class="cn(
      'h-10 w-full min-w-0 border-2 border-input bg-paper-3 px-3 text-md text-foreground placeholder:text-muted-foreground hover:bg-background read-only:bg-paper-2',
      'focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-ring',
      'aria-invalid:border-destructive',
      'disabled:cursor-not-allowed disabled:opacity-55',
      props.class,
    )"
  >
</template>
