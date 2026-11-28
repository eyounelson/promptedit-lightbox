<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import MatchStatus from '@/components/MatchStatus.vue';
import Plate from '@/components/Plate.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { report } from '@/routes/admin';
import type { ReportComparison, ReportDay, ReportUserDay } from '@/types';

const props = defineProps<{
    from: string;
    to: string;
    maxDays: number;
    isComparable: boolean;
    days: ReportDay[];
    users: ReportUserDay[];
    totals: ReportComparison;
}>();

const filter = useForm({ from: props.from, to: props.to });

const monthFormat = new Intl.DateTimeFormat('en-US', {
    month: 'short',
    timeZone: 'UTC',
});

function dayInWords(day: string): string {
    const date = new Date(`${day}T00:00:00Z`);

    return `${date.getUTCDate()} ${monthFormat.format(date)} ${date.getUTCFullYear()}`;
}

const rangeInWords = computed(
    () => `${dayInWords(props.from)} to ${dayInWords(props.to)}, UTC`,
);

function applyFilter(): void {
    filter.get(report.url(), { preserveScroll: true, preserveState: 'errors' });
}
</script>

<template>
    <div class="flex flex-col gap-12">
        <Head title="Admin report" />

        <Heading
            title="Admin report"
            description="Successful generations by the UTC day they completed. All amounts in US dollars, to nine decimals."
        />

        <form
            class="grid gap-x-4 gap-y-2 sm:grid-cols-[11rem_11rem_auto] sm:justify-start"
            novalidate
            @submit.prevent="applyFilter"
        >
            <div class="row-span-3 grid grid-rows-subgrid">
                <Label for="from">From</Label>
                <Input
                    id="from"
                    v-model="filter.from"
                    type="date"
                    name="from"
                    aria-describedby="from-error range-hint"
                    :aria-invalid="Boolean(filter.errors.from)"
                />
                <InputError id="from-error" :message="filter.errors.from" />
            </div>
            <div class="row-span-3 grid grid-rows-subgrid">
                <Label for="to">To</Label>
                <Input
                    id="to"
                    v-model="filter.to"
                    type="date"
                    name="to"
                    aria-describedby="to-error range-hint"
                    :aria-invalid="Boolean(filter.errors.to)"
                />
                <InputError id="to-error" :message="filter.errors.to" />
            </div>
            <Button
                type="submit"
                class="justify-self-start sm:col-start-3 sm:row-start-2"
                :disabled="filter.processing"
                :aria-busy="filter.processing"
            >
                <Spinner v-if="filter.processing" />
                Show
            </Button>
            <p id="range-hint" class="text-sm text-muted sm:col-span-full">
                At most {{ maxDays }} days, ending no later than today (UTC).
            </p>
        </form>

        <div class="flex flex-col gap-6">
            <p class="text-lg font-extrabold">{{ rangeInWords }}</p>

            <p class="text-sm text-muted">
                A mismatch can be temporary if a generation finished at
                Pixelforge before its webhook event reached Lightbox.
            </p>

            <p
                v-if="!isComparable"
                role="status"
                class="max-w-prose border-2 border-ink bg-paper-3 px-6 py-4 font-medium"
            >
                Lightbox couldn’t fetch Pixelforge’s usage report, so the
                comparison is unavailable. Our own figures are shown.
            </p>
        </div>

        <section aria-labelledby="per-day" class="flex flex-col gap-6">
            <h2 id="per-day" class="text-xl">Per day</h2>

            <Plate v-if="days.length === 0">
                <p class="text-lg font-extrabold">
                    No successful generations in this range
                </p>
            </Plate>

            <Plate v-else>
                <div
                    role="region"
                    aria-labelledby="per-day"
                    tabindex="0"
                    class="-mx-3 overflow-x-auto pb-2"
                >
                    <table
                        class="w-full text-left whitespace-nowrap [&_td]:px-3 [&_td]:py-3 [&_th]:px-3 [&_th]:py-3"
                    >
                        <caption class="sr-only">
                            {{
                                rangeInWords
                            }}
                        </caption>
                        <thead class="border-b-2 border-paper text-sm">
                            <tr>
                                <th
                                    scope="col"
                                    class="sticky left-0 bg-ink font-medium"
                                >
                                    Day
                                </th>
                                <th scope="col" class="text-right font-medium">
                                    Generations
                                </th>
                                <th scope="col" class="text-right font-medium">
                                    Users paid
                                </th>
                                <th scope="col" class="text-right font-medium">
                                    Provider cost
                                </th>
                                <th scope="col" class="text-right font-medium">
                                    Profit
                                </th>
                                <th scope="col" class="text-right font-medium">
                                    Pixelforge usage report
                                </th>
                                <th scope="col" class="font-medium">
                                    Comparison
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-rule">
                            <tr
                                v-for="row in days"
                                :key="row.day"
                                :class="
                                    row.matches === false
                                        ? 'bg-ink-2'
                                        : 'bg-ink'
                                "
                            >
                                <th
                                    scope="row"
                                    class="sticky left-0 bg-inherit text-md font-medium"
                                >
                                    {{ row.day }}
                                </th>
                                <td class="text-right">
                                    {{ row.generations }}
                                </td>
                                <td class="text-right">
                                    {{ row.paid.exact }}
                                </td>
                                <td class="text-right">
                                    {{ row.providerCost.exact }}
                                </td>
                                <td class="text-right">
                                    {{ row.profit.exact }}
                                </td>
                                <td
                                    class="text-right"
                                    :class="{
                                        'text-paper-muted':
                                            row.pixelforgeCost === null,
                                    }"
                                >
                                    {{
                                        row.pixelforgeCost?.exact ??
                                        'Unavailable'
                                    }}
                                </td>
                                <td>
                                    <MatchStatus :matches="row.matches" />
                                </td>
                            </tr>
                        </tbody>
                        <tfoot
                            class="border-t-2 border-paper text-lg font-extrabold"
                        >
                            <tr
                                :class="
                                    totals.matches === false
                                        ? 'bg-ink-2'
                                        : 'bg-ink'
                                "
                            >
                                <th
                                    scope="row"
                                    class="sticky left-0 bg-inherit text-left text-lg font-extrabold"
                                >
                                    Total
                                </th>
                                <td class="text-right text-accent-2">
                                    {{ totals.generations }}
                                </td>
                                <td class="text-right text-accent-2">
                                    {{ totals.paid.exact }}
                                </td>
                                <td class="text-right text-accent-2">
                                    {{ totals.providerCost.exact }}
                                </td>
                                <td class="text-right text-accent-2">
                                    {{ totals.profit.exact }}
                                </td>
                                <td
                                    class="text-right"
                                    :class="
                                        totals.pixelforgeCost === null
                                            ? 'font-medium text-paper-muted'
                                            : 'text-accent-2'
                                    "
                                >
                                    {{
                                        totals.pixelforgeCost?.exact ??
                                        'Unavailable'
                                    }}
                                </td>
                                <td class="text-md">
                                    <MatchStatus :matches="totals.matches" />
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </Plate>
        </section>

        <section aria-labelledby="per-user" class="flex flex-col gap-6">
            <h2 id="per-user" class="text-xl">Per user per day</h2>

            <Plate v-if="users.length === 0">
                <p class="text-lg font-extrabold">
                    No per-user figures in this range
                </p>
            </Plate>

            <Plate v-else>
                <div
                    role="region"
                    aria-labelledby="per-user"
                    tabindex="0"
                    class="-mx-3 overflow-x-auto pb-2"
                >
                    <table
                        class="w-full text-left whitespace-nowrap [&_td]:px-3 [&_td]:py-3 [&_th]:px-3 [&_th]:py-3"
                    >
                        <caption class="sr-only">
                            {{
                                rangeInWords
                            }}
                        </caption>
                        <thead class="border-b-2 border-paper text-sm">
                            <tr>
                                <th
                                    scope="col"
                                    class="sticky left-0 bg-ink font-medium"
                                >
                                    Day
                                </th>
                                <th scope="col" class="font-medium">User</th>
                                <th scope="col" class="text-right font-medium">
                                    Generations
                                </th>
                                <th scope="col" class="text-right font-medium">
                                    Users paid
                                </th>
                                <th scope="col" class="text-right font-medium">
                                    Provider cost
                                </th>
                                <th scope="col" class="text-right font-medium">
                                    Profit
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-rule">
                            <tr
                                v-for="row in users"
                                :key="`${row.day}-${row.email}`"
                            >
                                <th
                                    scope="row"
                                    class="sticky left-0 bg-ink text-md font-medium"
                                >
                                    {{ row.day }}
                                </th>
                                <td>{{ row.email }}</td>
                                <td class="text-right">
                                    {{ row.generations }}
                                </td>
                                <td class="text-right">
                                    {{ row.paid.exact }}
                                </td>
                                <td class="text-right">
                                    {{ row.providerCost.exact }}
                                </td>
                                <td class="text-right">
                                    {{ row.profit.exact }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </Plate>
        </section>
    </div>
</template>
