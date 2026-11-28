<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Plate from '@/components/Plate.vue';
import SampleGenerationBoard from '@/components/SampleGenerationBoard.vue';
import { Button } from '@/components/ui/button';
import LandingLayout from '@/layouts/LandingLayout.vue';
import { login, register } from '@/routes';
import heroPhoto from '../../images/landing/hero.jpg';

defineOptions({ layout: LandingLayout });

const headline = 'Estimate the price before you generate';

const firstStage = {
    title: '1. Buy credits to start',
    body: 'Credits are US dollars. New users start at $0 and buy credits in packs of $5, $10, or $25. Use “Buy credits” to add more; it is a fake purchase with no real payment.',
};

const estimateBreakdown = [
    { label: 'Text tokens', value: 'up to 14' },
    { label: 'Image tokens', value: '1,530' },
    { label: 'Output tokens', value: '6,450' },
    { label: 'Reasoning tokens', value: 'up to 8,000' },
];

const stageRow =
    'grid gap-x-8 gap-y-6 border-t-2 border-ink py-12 lg:grid-cols-12';
const stageHeading = 'text-2xl leading-none lg:col-span-5';
const stageContent = 'flex flex-col gap-8 lg:col-span-6 lg:col-start-7';

const laterStages = [
    {
        title: '3. Submitting reserves the estimate',
        body: 'You can submit a generation only when your available credits cover its estimate. Submitting reserves that estimate, so your available credits drop by that amount until the generation finishes. You can cancel a generation until Lightbox starts sending it to Pixelforge; a cancelled one shows as failed and is free.',
    },
    {
        title: '4. Live status, even under limits',
        body: 'Your history updates live every few seconds as each generation moves from queued to processing, then successful or failed. When Pixelforge hits a limit, the generation waits instead of failing, and its row says why and until when. Failed rows say what went wrong.',
    },
    {
        title: '5. Prices in fractions of a cent',
        body: 'When a generation is successful, its price is the provider cost plus a 25% markup; that payment is taken from your balance once and the reserved estimate is freed. Lightbox records prices in fractions of a cent and never rounds to cents. Pages show four decimals, with the exact figure on hover. Failed generations take nothing and free their reserved estimate.',
    },
];
</script>

<template>
    <main class="flex-1">
        <Head :title="headline" />

        <section
            class="relative isolate border-b-2 border-paper bg-ink text-paper"
        >
            <img
                :src="heroPhoto"
                alt=""
                width="1920"
                height="1280"
                fetchpriority="high"
                class="absolute inset-0 -z-10 size-full object-cover opacity-10"
            />
            <div
                class="page-container flex flex-col items-center gap-10 py-16 text-center md:py-44"
            >
                <h1>{{ headline }}</h1>
                <p class="lead">
                    Generate images on Pixelforge with live status and exact
                    credit prices.
                </p>
                <div class="mt-2 flex flex-wrap justify-center gap-4">
                    <Button
                        as-child
                        size="lg"
                        class="border-paper hover:bg-paper hover:text-ink focus-visible:outline-paper"
                    >
                        <Link :href="register()">Create an account</Link>
                    </Button>
                    <Button
                        as-child
                        size="lg"
                        variant="outline"
                        class="border-paper text-paper hover:bg-paper hover:text-ink focus-visible:outline-paper"
                    >
                        <Link :href="login()">Sign in</Link>
                    </Button>
                </div>
            </div>
        </section>

        <section
            aria-label="Sample generations"
            class="bg-ink pt-6 pb-(--section-gap-s) text-paper"
        >
            <div class="page-container">
                <SampleGenerationBoard />
            </div>
        </section>

        <section
            aria-labelledby="how-it-works"
            class="page-container pt-(--section-gap) pb-(--section-gap-s)"
        >
            <h2 id="how-it-works" class="mb-16">How it works</h2>

            <div :class="stageRow">
                <h3 :class="stageHeading">{{ firstStage.title }}</h3>
                <div :class="stageContent">
                    <p>{{ firstStage.body }}</p>
                </div>
            </div>

            <div :class="stageRow">
                <h3 :class="stageHeading">2. Estimate before you submit</h3>
                <div :class="stageContent">
                    <p>
                        Write a prompt, pick a size and quality, and optionally
                        add up to four reference image URLs. Text and reasoning
                        tokens vary, so Lightbox calculates the estimate from
                        Pixelforge’s highest published token counts and rates.
                        The price comes from the tokens Pixelforge actually
                        reports; it is usually lower.
                    </p>

                    <Plate>
                        <p class="font-medium">
                            A lighthouse on a cliff at dawn, oil painting
                        </p>
                        <p class="text-sm text-paper-muted">
                            1536x1024, high, 2 reference images
                        </p>
                        <p class="mt-8 text-sm font-medium text-paper-muted">
                            Estimate
                        </p>
                        <div
                            class="mt-4 flex flex-wrap items-end gap-x-6 gap-y-2"
                        >
                            <p
                                class="text-display-s leading-none font-extrabold tracking-display text-accent-2"
                            >
                                <span
                                    class="block text-sm font-medium tracking-normal text-paper-muted"
                                >
                                    Up to
                                </span>
                                $0.4667
                            </p>
                            <p class="text-paper-muted">
                                Lowest
                                <span class="font-extrabold text-paper"
                                    >$0.3573</span
                                >
                            </p>
                        </div>
                        <dl
                            class="mt-8 divide-y divide-ink-rule border-t-2 border-paper"
                        >
                            <div
                                v-for="row in estimateBreakdown"
                                :key="row.label"
                                class="flex justify-between gap-4 py-3"
                            >
                                <dt class="text-paper-muted">
                                    {{ row.label }}
                                </dt>
                                <dd class="font-medium">{{ row.value }}</dd>
                            </div>
                        </dl>
                    </Plate>
                </div>
            </div>

            <div
                v-for="stage in laterStages"
                :key="stage.title"
                :class="stageRow"
            >
                <h3 :class="stageHeading">{{ stage.title }}</h3>
                <div :class="stageContent">
                    <p>{{ stage.body }}</p>
                </div>
            </div>
        </section>

        <section class="bg-paper-2 py-(--section-gap-s)">
            <div
                class="page-container flex flex-col items-start gap-8 md:flex-row md:items-center md:justify-between"
            >
                <p class="text-title font-extrabold tracking-display">
                    Try Lightbox on Pixelforge
                </p>
                <div class="flex flex-wrap gap-4">
                    <Button as-child size="lg">
                        <Link :href="register()">Create an account</Link>
                    </Button>
                    <Button as-child size="lg" variant="outline">
                        <Link :href="login()">Sign in</Link>
                    </Button>
                </div>
            </div>
        </section>
    </main>
</template>
