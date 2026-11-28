import type { Money } from './generations';

export type NavItem = {
    title: string;
    href: string;
    amount?: Money;
    external?: boolean;
};
