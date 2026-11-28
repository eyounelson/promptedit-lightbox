<script setup lang="ts">
import { Link, useForm, useHttp, usePage } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { computed, nextTick, ref, watch } from 'vue';
import GenerationController from '@/actions/App/Http/Controllers/GenerationController';
import GenerationEstimateController from '@/actions/App/Http/Controllers/GenerationEstimateController';
import ChoiceCells from '@/components/ChoiceCells.vue';
import InputError from '@/components/InputError.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import Plate from '@/components/Plate.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index as credits } from '@/routes/credits';
import type { EstimateAmounts } from '@/types';

const props = defineProps<{
    sizes: string[];
    defaultSize: string;
    qualities: string[];
    defaultQuality: string;
    maxPromptLength: number;
    maxReferenceImages: number;
}>();

type Estimate =
    | { state: 'empty' }
    | { state: 'loading'; amounts: EstimateAmounts | null }
    | { state: 'ready'; amounts: EstimateAmounts }
    | { state: 'error'; message: string };

const estimateFailedMessage =
    'Couldn’t load the estimate right now. Try again in a moment.';

const form = useForm({
    prompt: '',
    size: props.defaultSize,
    quality: props.defaultQuality,
    reference_images: [] as string[],
});

const page = usePage();
const pricingError = ref<string | null>(null);
const creditsError = ref<string | null>(null);
const estimate = ref<Estimate>({ state: 'empty' });
const estimateRequest = useHttp<object, EstimateAmounts>({}).transform(
    estimateFields,
);

const promptLength = computed(() => [...form.prompt].length);
const isPromptTooLong = computed(
    () => promptLength.value > props.maxPromptLength,
);
const promptLengthText = computed(() => {
    const count = `${promptLength.value.toLocaleString('en-US')} of ${props.maxPromptLength.toLocaleString('en-US')} characters`;

    return isPromptTooLong.value ? `${count}, too long` : count;
});
const shownAmounts = computed(() =>
    estimate.value.state === 'ready' || estimate.value.state === 'loading'
        ? estimate.value.amounts
        : null,
);
const insufficientCredits = computed(
    () => shownAmounts.value?.insufficientCredits ?? null,
);

function filledReferenceImages(): string[] {
    return form.reference_images.filter((url) => url.trim() !== '');
}

function estimateFields() {
    return {
        prompt: form.prompt,
        size: form.size,
        quality: form.quality,
        reference_images: filledReferenceImages(),
    };
}

function httpExceptionMessage(response: {
    status: number;
    data: string;
}): string {
    if (response.status !== 503) {
        return estimateFailedMessage;
    }

    try {
        return JSON.parse(response.data).message ?? estimateFailedMessage;
    } catch {
        return estimateFailedMessage;
    }
}

const requestEstimate = useDebounceFn(() => {
    if (estimate.value.state !== 'loading') {
        return;
    }

    estimateRequest
        .post(GenerationEstimateController.url(), {
            onSuccess: (amounts) => {
                estimate.value = { state: 'ready', amounts };
            },
            onError: (errors) => {
                estimate.value = {
                    state: 'error',
                    message: Object.values(errors)[0],
                };
            },
            onHttpException: (response) => {
                estimate.value = {
                    state: 'error',
                    message: httpExceptionMessage(response),
                };
            },
            onNetworkError: () => {
                estimate.value = {
                    state: 'error',
                    message: estimateFailedMessage,
                };
            },
        })
        .catch(() => {});
}, 300);

watch([estimateFields, () => page.props.credits?.available.exact], () => {
    estimateRequest.cancel();

    if (form.prompt.trim() === '') {
        estimate.value = { state: 'empty' };

        return;
    }

    estimate.value = { state: 'loading', amounts: shownAmounts.value };
    requestEstimate();
});

async function addReferenceImage(): Promise<void> {
    form.reference_images.push('');
    await nextTick();
    document
        .getElementById(`reference_images.${form.reference_images.length - 1}`)
        ?.focus();
}

function removeReferenceImage(index: number): void {
    form.reference_images.splice(index, 1);
}

function submit(): void {
    if (form.processing) {
        return;
    }

    pricingError.value = null;
    creditsError.value = null;
    form.reference_images = filledReferenceImages();

    form.post(GenerationController.store.url(), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: (errors) => {
            pricingError.value = errors.pricing ?? null;
            creditsError.value = errors.credits ?? null;
            document.getElementById(Object.keys(errors)[0])?.focus();
        },
    });
}

defineExpose({
    focusPrompt: () => document.getElementById('prompt')?.focus(),
});
</script>

<template>
    <form
        class="grid gap-x-8 gap-y-10 lg:grid-cols-12"
        novalidate
        @submit.prevent="submit"
    >
        <div class="flex flex-col gap-8 lg:col-span-7">
            <div class="flex flex-col gap-2">
                <Label for="prompt">Prompt</Label>
                <textarea
                    id="prompt"
                    v-model="form.prompt"
                    class="min-h-32 w-full min-w-0 resize-y border-2 border-input bg-paper-3 px-3 py-2 text-md text-foreground placeholder:text-muted-foreground hover:bg-background focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-55 aria-invalid:border-destructive"
                    name="prompt"
                    rows="5"
                    aria-describedby="prompt-length prompt-error"
                    :aria-invalid="
                        Boolean(form.errors.prompt) || isPromptTooLong
                    "
                />
                <div class="flex flex-wrap justify-between gap-x-4 gap-y-1">
                    <InputError
                        id="prompt-error"
                        :message="form.errors.prompt"
                    />
                    <p
                        id="prompt-length"
                        class="ml-auto text-sm text-muted"
                        :class="{ 'text-destructive': isPromptTooLong }"
                    >
                        {{ promptLengthText }}
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap gap-x-10 gap-y-6">
                <ChoiceCells
                    v-model="form.size"
                    legend="Size"
                    name="size"
                    :options="sizes"
                />
                <ChoiceCells
                    v-model="form.quality"
                    legend="Quality"
                    name="quality"
                    :options="qualities"
                    v-slot="{ option }"
                >
                    <span class="capitalize">{{ option }}</span>
                </ChoiceCells>
            </div>

            <fieldset class="flex flex-col gap-3">
                <legend class="text-sm font-medium">Reference images</legend>
                <p class="-mt-1 text-sm text-muted">
                    Optional. Add up to {{ maxReferenceImages }} image URLs
                    (http or https).
                </p>
                <div
                    v-for="(referenceImage, index) in form.reference_images"
                    :key="index"
                    class="flex flex-col gap-2"
                >
                    <div class="flex gap-2">
                        <Input
                            :id="`reference_images.${index}`"
                            v-model="form.reference_images[index]"
                            type="url"
                            inputmode="url"
                            :name="`reference_images[${index}]`"
                            :aria-label="`Reference image URL ${index + 1}`"
                            :aria-invalid="
                                Boolean(
                                    form.errors[`reference_images.${index}`],
                                )
                            "
                        />
                        <Button
                            type="button"
                            variant="outline"
                            :aria-label="`Remove reference image ${index + 1}`"
                            @click="removeReferenceImage(index)"
                        >
                            Remove
                        </Button>
                    </div>
                    <InputError
                        :message="form.errors[`reference_images.${index}`]"
                    />
                </div>
                <InputError :message="form.errors.reference_images" />
                <Button
                    v-if="form.reference_images.length < maxReferenceImages"
                    type="button"
                    variant="outline"
                    class="self-start"
                    @click="addReferenceImage"
                >
                    Add a reference image
                </Button>
            </fieldset>
        </div>

        <div class="flex flex-col gap-4 lg:col-span-5">
            <Plate
                class="flex min-h-56 flex-col gap-4"
                aria-live="polite"
                :aria-busy="estimate.state === 'loading'"
            >
                <p class="text-sm font-medium text-paper-muted">Estimate</p>

                <p v-if="estimate.state === 'empty'" class="text-paper-muted">
                    Write a prompt to see the estimated price before you submit.
                </p>

                <p v-else-if="estimate.state === 'error'" class="text-paper">
                    {{ estimate.message }}
                </p>

                <p
                    v-else-if="!shownAmounts"
                    class="flex items-center gap-2 text-paper-muted"
                >
                    <Spinner />
                    Calculating the estimate…
                </p>

                <template v-else>
                    <div
                        class="flex flex-wrap items-end gap-x-6 gap-y-2"
                        :class="{ 'opacity-55': estimate.state === 'loading' }"
                    >
                        <p
                            class="text-display-s leading-none font-extrabold tracking-display text-accent-2"
                        >
                            <span
                                class="block text-sm font-medium tracking-normal text-paper-muted"
                            >
                                Up to
                            </span>
                            <MoneyAmount :amount="shownAmounts.estimate" />
                        </p>
                        <p class="text-paper-muted">
                            Lowest
                            <MoneyAmount
                                class="font-extrabold text-paper"
                                :amount="shownAmounts.lowest"
                            />
                        </p>
                    </div>
                    <p class="text-sm text-paper-muted">
                        <template v-if="estimate.state === 'loading'">
                            Updating the estimate…
                        </template>
                        <template v-else>
                            Estimated from Pixelforge’s highest published token
                            counts. Once the generation is successful, the price
                            comes from the tokens Pixelforge reports; it is
                            usually lower. Failed generations are free.
                        </template>
                    </p>
                    <p
                        v-if="insufficientCredits"
                        id="insufficient-credits"
                        class="border-t-2 border-paper pt-4 text-paper"
                    >
                        You are
                        <MoneyAmount
                            class="font-extrabold text-accent-2"
                            :amount="insufficientCredits"
                        />
                        short of the estimate.
                        <Link
                            :href="credits()"
                            class="font-extrabold whitespace-nowrap underline decoration-2 underline-offset-4 hover:text-accent-2"
                        >
                            Buy credits
                        </Link>
                    </p>
                </template>
            </Plate>

            <InputError role="alert" :message="pricingError ?? undefined" />

            <p
                v-if="creditsError"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ creditsError }}
                <TextLink :href="credits()">Buy credits</TextLink>
            </p>

            <Button
                type="submit"
                :disabled="form.processing || insufficientCredits !== null"
                :aria-busy="form.processing"
                :aria-describedby="
                    insufficientCredits ? 'insufficient-credits' : undefined
                "
            >
                <Spinner v-if="form.processing" />
                Generate
            </Button>
        </div>
    </form>
</template>
