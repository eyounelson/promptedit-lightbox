<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
</script>

<template>
    <div class="flex flex-col gap-10">
        <Head title="Generations" />

        <Heading title="Generations" />

        <section
            aria-labelledby="no-generations"
            class="border-2 border-ink bg-paper-3"
        >
            <div
                aria-hidden="true"
                class="hidden border-b-2 border-ink px-6 py-3 text-sm font-medium text-muted md:grid md:grid-cols-12 md:gap-8"
            >
                <span class="md:col-span-6">Prompt</span>
                <span class="md:col-span-2">Status</span>
                <span class="md:col-span-2">Estimate</span>
                <span class="md:col-span-2">Price</span>
            </div>
            <div class="flex max-w-prose flex-col gap-3 px-6 py-12 md:py-16">
                <h2 id="no-generations" class="text-xl">No generations yet</h2>
                <p>
                    Your generations appear here as you submit them, each with
                    its live status, estimate, and final price.
                </p>
                <p class="text-muted">
                    The submission form is not built yet; it arrives later.
                </p>
            </div>
        </section>
    </div>
</template>
