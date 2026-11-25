<script setup lang="ts">
type SampleGeneration = {
    prompt: string;
    settings: string;
    status: 'Queued' | 'Processing' | 'Successful' | 'Failed';
    estimate: string;
    price: string | null;
};

/**
 * Real estimates and prices from Pixelforge's published rates plus the 25%
 * markup, shown as samples until the history page exists.
 */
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
        settings: '1024x1024, medium',
        status: 'Processing',
        estimate: '$0.0863',
        price: null,
    },
    {
        prompt: 'A fox asleep in a library',
        settings: '1024x1024, low',
        status: 'Failed',
        estimate: '$0.0219',
        price: '$0.0000',
    },
    {
        prompt: 'Night market under lanterns',
        settings: '1024x1536, medium',
        status: 'Queued',
        estimate: '$0.1138',
        price: null,
    },
];

const columns = 'md:grid md:grid-cols-12 md:items-baseline md:gap-8';
</script>

<template>
    <figure>
        <div
            aria-hidden="true"
            :class="columns"
            class="hidden border-b-2 border-paper pb-3 text-sm font-medium"
        >
            <span class="md:col-span-6">Prompt</span>
            <span class="md:col-span-2">Status</span>
            <span class="md:col-span-2">Estimate</span>
            <span class="md:col-span-2">Price</span>
        </div>

        <ol
            class="divide-y divide-ink-rule max-md:border-t-2 max-md:border-paper"
        >
            <li
                v-for="generation in generations"
                :key="generation.prompt"
                :class="columns"
                class="grid gap-4 py-5"
            >
                <div class="min-w-0 md:col-span-6">
                    <p class="font-medium">{{ generation.prompt }}</p>
                    <p class="text-sm text-paper-muted">
                        {{ generation.settings }}
                    </p>
                </div>

                <dl class="grid grid-cols-3 gap-3 md:contents">
                    <div class="md:col-span-2">
                        <dt class="text-sm text-paper-muted md:sr-only">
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
                                {{ generation.status }}
                            </span>
                        </dd>
                    </div>
                    <div class="md:col-span-2">
                        <dt class="text-sm text-paper-muted md:sr-only">
                            Estimate
                        </dt>
                        <dd
                            class="text-lg font-extrabold text-accent-2 md:text-title"
                        >
                            {{ generation.estimate }}
                        </dd>
                    </div>
                    <div class="md:col-span-2">
                        <dt class="text-sm text-paper-muted md:sr-only">
                            Price
                        </dt>
                        <dd v-if="generation.price">
                            <span
                                class="text-lg font-extrabold text-accent-2 md:text-title"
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
                        <dd v-else class="text-paper-muted">Pending</dd>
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
