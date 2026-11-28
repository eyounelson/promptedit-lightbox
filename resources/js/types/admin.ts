import type { Money } from './generations';

export type ReportFigures = {
    generations: number;
    paid: Money;
    providerCost: Money;
    profit: Money;
};

export type ReportComparison = ReportFigures & {
    pixelforgeCost: Money | null;
    matches: boolean | null;
};

export type ReportDay = ReportComparison & {
    day: string;
};

export type ReportUserDay = ReportFigures & {
    day: string;
    email: string;
};
