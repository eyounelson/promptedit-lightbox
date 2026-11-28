export type Money = {
    display: string;
    exact: string;
};

export type GenerationStatus =
    | 'queued'
    | 'processing'
    | 'successful'
    | 'failed';

export type Generation = {
    reference: string;
    prompt: string;
    size: string;
    quality: string;
    referenceImages: string[];
    status: GenerationStatus;
    isFinal: boolean;
    waitingLine: string | null;
    waitingReason: string | null;
    estimate: Money;
    price: Money | null;
    imageUrl: string | null;
    errorMessage: string | null;
    canBeCancelled: boolean;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type EstimateAmounts = {
    estimate: Money;
    lowest: Money;
    insufficientCredits: Money | null;
};
