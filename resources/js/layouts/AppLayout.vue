<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { ExternalLink } from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import { Button } from '@/components/ui/button';
import { Toaster } from '@/components/ui/sonner';
import { logout } from '@/routes';
import { report } from '@/routes/admin';
import { index as credits } from '@/routes/credits';
import { index as generations } from '@/routes/generations';
import { index as horizon } from '@/routes/horizon';
import type { NavItem } from '@/types';

const page = usePage();

const navigation = computed<NavItem[]>(() => [
    { title: 'Generations', href: generations.url() },
    {
        title: 'Credits',
        href: credits.url(),
        amount: page.props.credits?.available,
    },
    ...(page.props.auth.isAdmin
        ? [
              { title: 'Admin report', href: report.url() },
              { title: 'Horizon', href: horizon.url(), external: true },
          ]
        : []),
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
                    class="order-last flex w-full flex-wrap gap-x-6"
                    :class="
                        page.props.auth.isAdmin
                            ? 'xl:order-none xl:w-auto'
                            : 'sm:order-none sm:w-auto'
                    "
                >
                    <component
                        :is="item.external ? 'a' : Link"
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
                        <ExternalLink
                            v-if="item.external"
                            class="size-4"
                            aria-hidden="true"
                        />
                        <span v-if="item.external" class="sr-only">
                            (queue dashboard, leaves Lightbox)
                        </span>
                    </component>
                </nav>

                <div
                    class="ml-auto flex min-w-0 flex-1 items-center justify-end gap-4"
                >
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
