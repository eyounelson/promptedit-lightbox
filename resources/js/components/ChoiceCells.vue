<script setup lang="ts">
defineProps<{
    legend: string;
    name: string;
    options: string[];
}>();

const model = defineModel<string>({ required: true });
</script>

<template>
    <fieldset>
        <legend class="mb-2 text-sm font-medium">{{ legend }}</legend>
        <div class="flex flex-wrap">
            <label
                v-for="option in options"
                :key="option"
                class="relative -ml-0.5 inline-flex min-h-11 cursor-pointer items-center border-2 border-ink bg-paper-3 px-4 text-sm font-medium first:ml-0 not-has-checked:hover:bg-paper-2 active:translate-y-px has-checked:bg-ink has-checked:text-paper has-focus-visible:z-10 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring has-disabled:cursor-not-allowed has-disabled:opacity-55"
            >
                <input
                    v-model="model"
                    type="radio"
                    :name="name"
                    :value="option"
                    class="sr-only"
                />
                <slot :option="option">{{ option }}</slot>
            </label>
        </div>
    </fieldset>
</template>
