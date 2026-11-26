<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { computed, useTemplateRef, watch } from 'vue';
import GenerationForm from '@/components/GenerationForm.vue';
import GenerationRow from '@/components/GenerationRow.vue';
import Heading from '@/components/Heading.vue';
import Plate from '@/components/Plate.vue';
import { Button } from '@/components/ui/button';
import type { Generation, Paginated } from '@/types';

const props = defineProps<{
    sizes: string[];
    defaultSize: string;
    qualities: string[];
    defaultQuality: string;
    maxPromptLength: number;
    maxReferenceImages: number;
    generations: Paginated<Generation>;
}>();

const generationForm = useTemplateRef('generationForm');

const hasUnfinishedGenerations = computed(() =>
    props.generations.data.some((generation) => !generation.isFinal),
);

const { start, stop } = usePoll(
    2000,
    { only: ['generations'] },
    { autoStart: false },
);

watch(
    hasUnfinishedGenerations,
    (isUnfinished) => (isUnfinished ? start() : stop()),
    { immediate: true },
);
</script>

<template>
    <div class="flex flex-col gap-12">
        <Head title="Generations" />

        <Heading title="Generations" />

        <section aria-labelledby="new-generation" class="flex flex-col gap-6">
            <h2 id="new-generation" class="text-xl">New generation</h2>
            <GenerationForm
                ref="generationForm"
                :sizes="sizes"
                :default-size="defaultSize"
                :qualities="qualities"
                :default-quality="defaultQuality"
                :max-prompt-length="maxPromptLength"
                :max-reference-images="maxReferenceImages"
            />
        </section>

        <section aria-labelledby="history" class="flex flex-col gap-6">
            <h2 id="history" class="text-xl">History</h2>

            <Plate
                v-if="generations.total === 0"
                class="flex flex-col items-start gap-4"
            >
                <p class="text-lg font-extrabold">No generations yet</p>
                <p class="max-w-prose">
                    Each generation you submit is listed here, newest first,
                    with its status, its estimate, its price and its image.
                </p>
                <Button
                    type="button"
                    variant="inverse"
                    @click="generationForm?.focusPrompt()"
                >
                    Write a prompt
                </Button>
            </Plate>

            <Plate v-else>
                <div
                    class="lg:grid lg:grid-cols-[6rem_minmax(0,1fr)_12rem_7rem_7rem_auto] lg:gap-x-6"
                >
                    <div
                        aria-hidden="true"
                        class="hidden border-b-2 border-paper py-3 text-sm font-medium lg:col-span-full lg:grid lg:grid-cols-subgrid"
                    >
                        <span>Image</span>
                        <span>Prompt</span>
                        <span>Status</span>
                        <span>Estimate</span>
                        <span>Price</span>
                    </div>

                    <ol
                        class="divide-y divide-ink-rule lg:col-span-full lg:grid lg:grid-cols-subgrid"
                    >
                        <GenerationRow
                            v-for="generation in generations.data"
                            :key="generation.reference"
                            :generation="generation"
                        />
                    </ol>

                    <p
                        v-if="generations.data.length === 0"
                        class="py-6 lg:col-span-full"
                    >
                        There are no generations on this page.
                    </p>
                </div>
            </Plate>

            <nav
                v-if="generations.last_page > 1"
                aria-label="History pages"
                class="grid grid-cols-[1fr_auto_1fr] items-center gap-4"
            >
                <Button
                    v-if="generations.prev_page_url"
                    as-child
                    variant="outline"
                    class="justify-self-start"
                >
                    <Link
                        :href="generations.prev_page_url"
                        preserve-scroll
                        preserve-state
                    >
                        Newer
                    </Link>
                </Button>
                <p class="col-start-2 text-sm text-muted">
                    Page {{ generations.current_page }} of
                    {{ generations.last_page }}
                </p>
                <Button
                    v-if="generations.next_page_url"
                    as-child
                    variant="outline"
                    class="col-start-3 justify-self-end"
                >
                    <Link
                        :href="generations.next_page_url"
                        preserve-scroll
                        preserve-state
                    >
                        Older
                    </Link>
                </Button>
            </nav>
        </section>
    </div>
</template>
