<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import GenerationController from '@/actions/App/Http/Controllers/GenerationController';
import MoneyAmount from '@/components/MoneyAmount.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { Generation, GenerationStatus } from '@/types';

const props = defineProps<{
    generation: Generation;
}>();

const statusLabels: Record<GenerationStatus, string> = {
    queued: 'Queued',
    processing: 'Processing',
    successful: 'Successful',
    failed: 'Failed',
};

const imagePlaceholders: Record<GenerationStatus, string> = {
    queued: 'No image yet',
    processing: 'No image yet',
    successful: 'Image link expired',
    failed: 'No image',
};

const isCancelling = ref(false);
const cancelError = ref<string | null>(null);

function cancel(): void {
    cancelError.value = null;

    router.delete(
        GenerationController.destroy.url(props.generation.reference),
        {
            preserveScroll: true,
            onStart: () => {
                isCancelling.value = true;
            },
            onFinish: () => {
                isCancelling.value = false;
            },
            onError: (errors) => {
                cancelError.value = errors.cancel ?? null;
            },
        },
    );
}
</script>

<template>
    <li
        class="grid grid-cols-[4.5rem_minmax(0,1fr)] gap-x-4 gap-y-4 py-5 lg:col-span-full lg:grid-cols-subgrid lg:items-start"
    >
        <a
            v-if="generation.imageUrl"
            :href="generation.imageUrl"
            target="_blank"
            rel="noopener"
            class="block border-2 border-ink-rule hover:border-paper"
            :aria-label="`Open the image for: ${generation.prompt}`"
        >
            <img
                :src="generation.imageUrl"
                alt=""
                width="96"
                height="96"
                loading="lazy"
                class="aspect-square w-full object-cover"
            />
        </a>
        <div
            v-else
            class="flex aspect-square items-center justify-center border-2 border-ink-rule p-1 text-center text-xs text-paper-muted"
        >
            {{ imagePlaceholders[generation.status] }}
        </div>

        <div class="flex min-w-0 flex-col gap-1">
            <p class="font-medium break-words">{{ generation.prompt }}</p>
            <p class="text-sm text-paper-muted">
                {{ generation.size }}, {{ generation.quality }},
                {{ generation.referenceImages.length }} reference
                {{
                    generation.referenceImages.length === 1 ? 'image' : 'images'
                }}
            </p>
            <p v-if="generation.waitingReason" class="mt-2 text-sm">
                {{ generation.waitingReason }}
            </p>
            <p v-if="generation.errorMessage" class="mt-2 text-sm">
                {{ generation.errorMessage }}
            </p>
            <p v-if="cancelError" role="alert" class="mt-2 text-sm">
                <span class="bg-accent-2 px-1 font-medium text-ink">
                    Not cancelled
                </span>
                {{ cancelError }}
            </p>
        </div>

        <dl class="col-span-2 grid grid-cols-2 gap-3 lg:contents">
            <div class="col-span-2 lg:col-span-1">
                <dt class="text-sm text-paper-muted lg:sr-only">Status</dt>
                <dd>
                    <span
                        v-if="generation.status === 'failed'"
                        class="bg-accent-2 px-2 py-1 font-medium text-ink"
                    >
                        {{ statusLabels.failed }}
                    </span>
                    <span
                        v-else
                        :class="{
                            'text-paper-muted': generation.status === 'queued',
                        }"
                    >
                        {{
                            generation.waitingLine ??
                            statusLabels[generation.status]
                        }}
                    </span>
                </dd>
            </div>
            <div>
                <dt class="text-sm text-paper-muted lg:sr-only">Estimate</dt>
                <dd class="text-lg font-extrabold text-accent-2">
                    <MoneyAmount :amount="generation.estimate" />
                </dd>
            </div>
            <div>
                <dt class="text-sm text-paper-muted lg:sr-only">Price</dt>
                <dd v-if="generation.price">
                    <MoneyAmount
                        class="text-lg font-extrabold text-accent-2"
                        :amount="generation.price"
                    />
                    <span
                        v-if="generation.status === 'failed'"
                        class="block text-sm text-paper-muted"
                    >
                        Nothing paid
                    </span>
                </dd>
                <dd v-else class="text-lg text-paper-muted">
                    <span aria-hidden="true">—</span>
                    <span class="sr-only"
                        >Known once the generation finishes</span
                    >
                </dd>
            </div>
        </dl>

        <div
            v-if="generation.canBeCancelled"
            class="col-span-2 lg:col-span-1 lg:justify-self-end"
        >
            <Button
                type="button"
                variant="inverse"
                :disabled="isCancelling"
                :aria-busy="isCancelling"
                :aria-label="`Cancel the generation: ${generation.prompt}`"
                @click="cancel"
            >
                <Spinner v-if="isCancelling" />
                Cancel
            </Button>
        </div>
    </li>
</template>
