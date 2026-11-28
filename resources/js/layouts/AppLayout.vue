<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import { Button } from '@/components/ui/button';
import { Toaster } from '@/components/ui/sonner';
import { logout } from '@/routes';
import { index as credits } from '@/routes/credits';
import { index as generations } from '@/routes/generations';
import type { NavItem } from '@/types';

const page = usePage();

const navigation = computed<NavItem[]>(() => [
    { title: 'Generations', href: generations.url() },
    {
        title: 'Credits',
        href: credits.url(),
        amount: page.props.credits?.available,
    },
]);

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
                    class="order-last flex w-full flex-wrap gap-x-6 sm:order-none sm:w-auto"
                >
                    <Link
                        v-for="item in navigation"
                        :key="item.title"
                        :href="item.href"
                        :aria-current="isCurrent(item) ? 'page' : undefined"
                        class="group inline-flex min-h-11 items-center gap-2 font-medium whitespace-nowrap hover:text-accent aria-[current=page]:text-accent"
                    >
                        <span
                            class="underline-offset-8 group-hover:underline group-aria-[current=page]:underline group-aria-[current=page]:decoration-2"
                        >
                            {{ item.title }}
                        </span>
                        <MoneyAmount
                            v-if="item.amount"
                            class="bg-ink px-1.5 py-0.5 text-sm font-extrabold text-paper"
                            aria-live="polite"
                            :amount="item.amount"
                        />
                        <span v-if="item.amount" class="sr-only">
                            available
                        </span>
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
