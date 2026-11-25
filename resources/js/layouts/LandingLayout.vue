<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { home, login, register } from '@/routes';
import footerPhoto from '../../images/landing/footer.jpg';
</script>

<template>
    <div class="flex min-h-svh flex-col">
        <header class="border-b-2 border-ink">
            <nav
                aria-label="Main"
                class="page-container flex items-center justify-between gap-4 py-4 sm:grid sm:grid-cols-[1fr_auto_1fr]"
            >
                <TextLink
                    :href="login()"
                    class="order-last justify-self-start whitespace-nowrap sm:order-none"
                >
                    Sign in
                </TextLink>
                <Link
                    :href="home()"
                    class="text-2xl sm:text-3xl"
                    aria-label="Lightbox home"
                >
                    <AppLogo />
                </Link>
                <Button
                    as-child
                    variant="outline"
                    class="justify-self-end max-sm:hidden"
                >
                    <Link :href="register()">Create an account</Link>
                </Button>
            </nav>
        </header>

        <slot />

        <footer class="relative isolate bg-ink text-paper">
            <img
                :src="footerPhoto"
                alt=""
                width="1920"
                height="1280"
                loading="lazy"
                class="absolute inset-0 -z-10 size-full object-cover opacity-10"
            />
            <div class="page-container flex flex-col gap-6 py-16">
                <p>
                    Built for PromptEdit’s take-home assessment on Pixelforge, a
                    simulated provider. The images are placeholders and no real
                    money is used.
                </p>
                <a
                    href="https://github.com/eyounelson/promptedit-lightbox"
                    class="self-start font-medium whitespace-nowrap underline underline-offset-4 hover:no-underline focus-visible:outline-paper"
                >
                    Read the source on GitHub
                </a>
                <AppLogo class="text-xl" />
                <p data-credits class="text-sm">
                    Photographs by
                    <a
                        href="https://unsplash.com/photos/g704cq4BMC0"
                        class="underline underline-offset-4 hover:no-underline focus-visible:outline-paper"
                        >Jakub Żerdzicki</a
                    >
                    and
                    <a
                        href="https://unsplash.com/photos/1C202gyp2P0"
                        class="underline underline-offset-4 hover:no-underline focus-visible:outline-paper"
                        >Markus Spiske</a
                    >
                    on Unsplash.
                </p>
            </div>
        </footer>
    </div>
</template>
