export type GenerationStatus =
    | 'pending'
    | 'queued'
    | 'processing'
    | 'succeeded'
    | 'failed';

export type Generation = {
    id: string;
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
    status: GenerationStatus;
    estimated_min_price: string;
    estimated_max_price: string;
    price: string | null;
    tokens: {
        input_text: number;
        input_image: number;
        output: number;
        reasoning: number;
    } | null;
    image_url: string | null;
    image_expired: boolean;
    error_message: string | null;
    retryable: boolean;
    submit_attempts: number;
    created_at: string;
    started_at: string | null;
    completed_at: string | null;
};

export type TokenBreakdown = {
    input_text_tokens: number;
    input_image_tokens: number;
    output_tokens: number;
    reasoning_tokens: number;
};

export type Estimate = {
    min_tokens: TokenBreakdown;
    max_tokens: TokenBreakdown;
    min_price: string;
    max_price: string;
    balance: string;
    affordable: boolean;
    tokens_per_reference_image: number;
};

export type Paginated<T> = {
    data: T[];
    meta: {
        current_page: number;
        last_page: number;
        total: number;
    };
    links: {
        prev: string | null;
        next: string | null;
    };
};

export const isActive = (generation: Generation): boolean =>
    ['pending', 'queued', 'processing'].includes(generation.status);
