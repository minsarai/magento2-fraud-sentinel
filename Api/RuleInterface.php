<?php
/**
 * Risk Scoring Rule Interface
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Api;

/**
 * Risk scoring rule contract
 *
 * Each rule evaluates a specific fraud signal and returns points + reason.
 * Rules are aggregated by RiskScorer to produce a final score (0-100).
 */
interface RuleInterface
{
    /**
     * Evaluate the rule against order/customer context
     *
     * @param array $context Order and customer data for evaluation
     * @return array{points: int, reason: string, rule: string} Scoring result
     */
    public function evaluate(array $context): array;

    /**
     * Get the rule name identifier
     *
     * @return string Rule name (e.g., 'account_age', 'velocity')
     */
    public function getName(): string;
}
