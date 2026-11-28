import type { Money } from './generations';

export type Credits = {
    balance: Money;
    reserved: Money;
    available: Money;
};

export type CreditPack = {
    amount: string;
    label: string;
};

export type CreditTransaction = {
    id: number;
    type: 'purchase' | 'payment';
    amount: Money;
    balanceAfter: Money;
    prompt: string | null;
    createdAt: string;
};
