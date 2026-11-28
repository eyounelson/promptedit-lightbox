<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { store } from '@/actions/App/Http/Controllers/CreditTransactionController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import Plate from '@/components/Plate.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { CreditPack, CreditTransaction, Paginated } from '@/types';

defineProps<{
    packs: CreditPack[];
    transactions: Paginated<CreditTransaction>;
}>();

const page = usePage();

const purchase = useForm({ amount: '' });

const transactionLabels: Record<CreditTransaction['type'], string> = {
    purchase: 'Purchase',
    payment: 'Payment',
};

function buy(pack: CreditPack): void {
    purchase.amount = pack.amount;
    purchase.post(store.url(), { preserveScroll: true });
}
</script>

<template>
    <div class="flex flex-col gap-12">
        <Head title="Credits" />

        <Heading title="Credits" />

        <div class="grid gap-x-8 gap-y-10 lg:grid-cols-12 lg:items-start">
            <Plate
                v-if="page.props.credits"
                class="flex flex-col gap-6 lg:col-span-5"
                aria-live="polite"
            >
                <dl>
                    <div class="flex flex-col gap-2">
                        <dt class="text-sm font-medium text-paper-muted">
                            Available
                        </dt>
                        <dd
                            class="text-display-s leading-none font-extrabold tracking-display break-words text-accent-2"
                        >
                            <MoneyAmount
                                :amount="page.props.credits.available"
                            />
                        </dd>
                    </div>
                </dl>
                <dl class="divide-y divide-ink-rule border-t-2 border-paper">
                    <div class="flex items-baseline justify-between gap-4 py-3">
                        <dt class="text-paper-muted">Balance</dt>
                        <dd class="font-medium">
                            <MoneyAmount :amount="page.props.credits.balance" />
                        </dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-4 py-3">
                        <dt class="text-paper-muted">Reserved</dt>
                        <dd class="font-medium">
                            <MoneyAmount
                                :amount="page.props.credits.reserved"
                            />
                        </dd>
                    </div>
                </dl>
                <p class="text-sm text-paper-muted">
                    Available is your balance minus estimates reserved for
                    unfinished generations. Once a generation finishes, its
                    estimate is freed; you pay the price only if it is
                    successful.
                </p>
            </Plate>

            <section
                aria-labelledby="buy-credits"
                class="flex flex-col gap-6 lg:col-span-7"
            >
                <h2 id="buy-credits" class="text-xl">Buy credits</h2>
                <p class="-mt-1 text-sm text-muted">
                    Demo only. Credits are added to your balance at once, with
                    no real payment.
                </p>
                <div class="grid grid-cols-3">
                    <Button
                        v-for="pack in packs"
                        :key="pack.amount"
                        type="button"
                        variant="outline"
                        class="relative h-auto min-w-0 py-5 not-first:-ml-0.5 focus-visible:z-10"
                        :disabled="purchase.processing"
                        :aria-busy="
                            purchase.processing &&
                            purchase.amount === pack.amount
                        "
                        @click="buy(pack)"
                    >
                        <span class="block">
                            <span
                                class="flex items-center justify-center gap-2 font-medium"
                            >
                                <Spinner
                                    v-if="
                                        purchase.processing &&
                                        purchase.amount === pack.amount
                                    "
                                />
                                Buy
                            </span>
                            <span class="block text-2xl tracking-display">
                                {{ pack.label }}
                            </span>
                        </span>
                    </Button>
                </div>
                <InputError role="alert" :message="purchase.errors.amount" />
            </section>
        </div>

        <section aria-labelledby="transactions" class="flex flex-col gap-6">
            <h2 id="transactions" class="text-xl">Transactions</h2>

            <Plate
                v-if="transactions.total === 0"
                class="flex flex-col items-start gap-4"
            >
                <p class="text-lg font-extrabold">No transactions yet</p>
                <p class="max-w-prose">
                    Credit purchases and payments for successful generations
                    appear here, newest first, with each amount and the balance
                    after.
                </p>
            </Plate>

            <Plate v-else>
                <div
                    class="lg:grid lg:grid-cols-[13rem_minmax(0,1fr)_9rem_9rem] lg:gap-x-6"
                >
                    <div
                        aria-hidden="true"
                        class="hidden border-b-2 border-paper py-3 text-sm font-medium lg:col-span-full lg:grid lg:grid-cols-subgrid"
                    >
                        <span>Date</span>
                        <span>Transaction</span>
                        <span class="text-right">Amount</span>
                        <span class="text-right">Balance after</span>
                    </div>

                    <ol
                        class="divide-y divide-ink-rule lg:col-span-full lg:grid lg:grid-cols-subgrid"
                    >
                        <li
                            v-for="transaction in transactions.data"
                            :key="transaction.id"
                            class="grid gap-y-3 py-5 lg:col-span-full lg:grid-cols-subgrid lg:items-baseline"
                        >
                            <p class="text-sm text-paper-muted">
                                {{ transaction.createdAt }}
                            </p>
                            <div class="flex min-w-0 flex-col gap-1">
                                <p class="font-medium">
                                    {{ transactionLabels[transaction.type] }}
                                </p>
                                <p
                                    v-if="transaction.prompt"
                                    class="text-sm break-words text-paper-muted"
                                >
                                    {{ transaction.prompt }}
                                </p>
                            </div>
                            <dl class="grid grid-cols-2 gap-3 lg:contents">
                                <div class="lg:text-right">
                                    <dt
                                        class="text-sm text-paper-muted lg:sr-only"
                                    >
                                        Amount
                                    </dt>
                                    <dd
                                        class="text-lg font-extrabold text-accent-2"
                                    >
                                        <MoneyAmount
                                            :amount="transaction.amount"
                                        />
                                    </dd>
                                </div>
                                <div class="lg:text-right">
                                    <dt
                                        class="text-sm text-paper-muted lg:sr-only"
                                    >
                                        Balance after
                                    </dt>
                                    <dd class="text-lg">
                                        <MoneyAmount
                                            :amount="transaction.balanceAfter"
                                        />
                                    </dd>
                                </div>
                            </dl>
                        </li>
                    </ol>

                    <p
                        v-if="transactions.data.length === 0"
                        class="py-6 lg:col-span-full"
                    >
                        No transactions on this page.
                    </p>
                </div>
            </Plate>

            <nav
                v-if="transactions.last_page > 1"
                aria-label="Transaction pages"
                class="grid grid-cols-[1fr_auto_1fr] items-center gap-4"
            >
                <Button
                    v-if="transactions.prev_page_url"
                    as-child
                    variant="outline"
                    class="justify-self-start"
                >
                    <Link
                        :href="transactions.prev_page_url"
                        preserve-scroll
                        preserve-state
                    >
                        Newer
                    </Link>
                </Button>
                <p class="col-start-2 text-sm text-muted">
                    Page {{ transactions.current_page }} of
                    {{ transactions.last_page }}
                </p>
                <Button
                    v-if="transactions.next_page_url"
                    as-child
                    variant="outline"
                    class="col-start-3 justify-self-end"
                >
                    <Link
                        :href="transactions.next_page_url"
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
