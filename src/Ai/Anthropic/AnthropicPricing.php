<?php

namespace App\Ai\Anthropic;

/**
 * Anthropic list prices in USD per million tokens (standard tier, checked 2026-11).
 * Only used to estimate the cost stored with each question; the invoice is authoritative.
 */
final class AnthropicPricing
{
    /** model => [input, output, cache read]. Cache writes (5 min) cost 1.25 × input. */
    private const PRICES = [
        'claude-opus-5-5' => [4.00, 20.00, 0.20],
        'claude-opus-5' => [5.00, 25.00, 0.50],
        'claude-opus-4-8' => [5.00, 25.00, 0.50],
        'claude-sonnet-5-5' => [2.00, 10.00, 0.10],
        'claude-sonnet-5' => [2.00, 10.00, 0.20],
        'claude-haiku-5-5' => [0.10, 0.50, 0.01],
        'claude-fable-5-2' => [8.00, 40.00, 0.20],
    ];

    /**
     * @return string|null cost with 6 decimals, or null when the model's price is unknown
     */
    public static function cost(string $model, int $inputTokens, int $outputTokens, int $cacheReadTokens = 0, int $cacheCreationTokens = 0): ?string
    {
        $prices = self::PRICES[$model] ?? null;
        if (null === $prices) {
            return null;
        }
        [$input, $output, $cacheRead] = $prices;

        $cost = ($inputTokens * $input
            + $outputTokens * $output
            + $cacheReadTokens * $cacheRead
            + $cacheCreationTokens * $input * 1.25) / 1_000_000;

        return number_format($cost, 6, '.', '');
    }
}
