<script setup lang="ts">
type SampleGeneration = {
    prompt: string;
    settings: string;
    status: 'Queued' | 'Processing' | 'Successful' | 'Failed';
    waitingLine?: string;
    reason?: string;
    estimate: string;
    price: string | null;
};

const generations: SampleGeneration[] = [
    {
        prompt: 'A lighthouse on a cliff at dawn, oil painting',
        settings: '1536x1024, high, 2 reference images',
        status: 'Successful',
        estimate: '$0.4667',
        price: '$0.3915',
    },
    {
        prompt: 'Paper boats on a canal in the rain',
        settings: '1024x1024, medium, 0 reference images',
        status: 'Processing',
        estimate: '$0.0863',
        price: null,
    },
    {
        prompt: 'A fox asleep in a library',
        settings: '1024x1024, low, 0 reference images',
        status: 'Failed',
        reason: 'Pixelforge rejected this prompt. This generation costs nothing; try a different prompt.',
        estimate: '$0.0219',
        price: '$0.0000',
    },
    {
        prompt: 'Night market under lanterns',
        settings: '1024x1536, medium, 0 reference images',
        status: 'Queued',
        waitingLine: 'Queued, resumes in 5 seconds',
        reason: 'Pixelforge is at its limit for generations running at once.',
        estimate: '$0.1138',
        price: null,
    },
];

const columns = 'lg:grid lg:grid-cols-12 lg:items-baseline lg:gap-8';
</script>

<template>
    <figure>
        <div
            aria-hidden="true"
            :class="columns"
            class="hidden border-b-2 border-paper pb-3 text-sm font-medium"
        >
            <span class="lg:col-span-5">Prompt</span>
            <span class="lg:col-span-3">Status</span>
            <span class="lg:col-span-2">Estimate</span>
            <span class="lg:col-span-2">Price</span>
        </div>

        <ol
            class="divide-y divide-ink-rule max-lg:border-t-2 max-lg:border-paper"
        >
            <li
                v-for="generation in generations"
                :key="generation.prompt"
                :class="columns"
                class="grid gap-4 py-5"
            >
                <div class="flex min-w-0 flex-col gap-1 lg:col-span-5">
                    <p class="font-medium break-words">
                        {{ generation.prompt }}
                    </p>
                    <p class="text-sm text-paper-muted">
                        {{ generation.settings }}
                    </p>
                    <p v-if="generation.reason" class="mt-2 text-sm">
                        {{ generation.reason }}
                    </p>
                </div>

                <dl class="grid grid-cols-2 gap-3 lg:contents">
                    <div class="col-span-2 lg:col-span-3">
                        <dt class="text-sm text-paper-muted lg:sr-only">
                            Status
                        </dt>
                        <dd>
                            <span
                                v-if="generation.status === 'Failed'"
                                class="bg-accent-2 px-2 py-1 font-medium text-ink"
                            >
                                Failed
                            </span>
                            <span
                                v-else
                                :class="{
                                    'text-paper-muted':
                                        generation.status === 'Queued',
                                }"
                            >
                                {{
                                    generation.waitingLine ?? generation.status
                                }}
                            </span>
                        </dd>
                    </div>
                    <div class="lg:col-span-2">
                        <dt class="text-sm text-paper-muted lg:sr-only">
                            Estimate
                        </dt>
                        <dd
                            class="text-lg font-extrabold text-accent-2 lg:text-title"
                        >
                            {{ generation.estimate }}
                        </dd>
                    </div>
                    <div class="lg:col-span-2">
                        <dt class="text-sm text-paper-muted lg:sr-only">
                            Price
                        </dt>
                        <dd v-if="generation.price">
                            <span
                                class="text-lg font-extrabold text-accent-2 lg:text-title"
                            >
                                {{ generation.price }}
                            </span>
                            <span
                                v-if="generation.status === 'Failed'"
                                class="block text-sm text-paper-muted"
                            >
                                Free
                            </span>
                        </dd>
                        <dd v-else class="text-lg text-paper-muted">Not set</dd>
                    </div>
                </dl>
            </li>
        </ol>

        <figcaption class="mt-6 text-paper-muted">
            Sample rows priced from Pixelforge’s published rates plus the 25%
            markup.
        </figcaption>
    </figure>
</template>
