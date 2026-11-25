<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import Heading from '@/components/Heading.vue';
import { home } from '@/routes';

const { title = '', description = '' } = defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div class="flex min-h-svh flex-col">
        <header class="border-b-2 border-ink">
            <div class="page-container flex justify-center py-4">
                <Link
                    :href="home()"
                    class="text-3xl"
                    aria-label="Lightbox home"
                >
                    <AppLogo />
                </Link>
            </div>
        </header>

        <main class="page-container flex flex-1 justify-center py-16">
            <div class="flex w-full max-w-md flex-col gap-10">
                <Heading :title="title" :description="description" />
                <slot />
            </div>
        </main>
    </div>
</template>
