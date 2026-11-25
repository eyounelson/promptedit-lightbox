<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import { Button } from '@/components/ui/button';
import { Toaster } from '@/components/ui/sonner';
import { logout } from '@/routes';
import { index as generations } from '@/routes/generations';
import type { NavItem } from '@/types';

const page = usePage();

const navigation: NavItem[] = [
    { title: 'Generations', href: generations.url() },
];

function isCurrent(item: NavItem): boolean {
    return page.url.startsWith(item.href);
}
</script>

<template>
    <div class="flex min-h-svh flex-col">
        <header class="border-b-2 border-ink">
            <div
                class="page-container flex flex-wrap items-center gap-x-6 py-2 sm:gap-x-10"
            >
                <Link
                    :href="generations()"
                    class="text-xl"
                    aria-label="Lightbox home"
                >
                    <AppLogo />
                </Link>

                <nav
                    aria-label="Main"
                    class="order-last flex w-full gap-6 sm:order-none sm:w-auto"
                >
                    <Link
                        v-for="item in navigation"
                        :key="item.title"
                        :href="item.href"
                        :aria-current="isCurrent(item) ? 'page' : undefined"
                        class="inline-flex min-h-11 items-center font-medium underline-offset-8 hover:text-accent hover:underline aria-[current=page]:text-accent aria-[current=page]:underline aria-[current=page]:decoration-2"
                    >
                        {{ item.title }}
                    </Link>
                </nav>

                <div class="ml-auto flex min-w-0 items-center gap-4">
                    <span class="truncate text-sm text-muted">
                        {{ page.props.auth.user.name }}
                    </span>
                    <Button as-child variant="link" class="px-0">
                        <Link
                            :href="logout()"
                            as="button"
                            data-test="logout-button"
                            @click="router.flushAll()"
                        >
                            Sign out
                        </Link>
                    </Button>
                </div>
            </div>
        </header>

        <main class="page-container flex-1 py-12">
            <slot />
        </main>

        <Toaster />
    </div>
</template>
