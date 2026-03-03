<?php
/**
 * Risk Scorer - Central scoring engine
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model;

use Minsar\FraudSentinel\Api\RuleInterface;
use Minsar\FraudSentinel\Model\Ai\ClientFactory as AiClientFactory;
use Psr\Log\LoggerInterface;

/**
 * Risk Scorer
 *
 * Aggregates all risk rules, calculates final score (0-100),
 * determines action (alert/hold/block), creates incidents,
 * and optionally triggers AI analysis.
 */
class RiskScorer
{
    /**
     * Constructor
     *
     * @param array $rules Array of RuleInterface implementations (injected via di.xml)
     * @param Settings $settings Module configuration
     * @param RiskScoreFactory $riskScoreFactory RiskScore model factory
     * @param IncidentFactory $incidentFactory Incident model factory
     * @param AiClientFactory $aiClientFactory AI client factory
     * @param LoggerInterface $logger Logger instance
     */
    public function __construct(
        private readonly array $rules,
        private readonly Settings $settings,
        private readonly RiskScoreFactory $riskScoreFactory,
        private readonly IncidentFactory $incidentFactory,
        private readonly AiClientFactory $aiClientFactory,
        private readonly LoggerInterface $logger
    ) {}

    /**
     * Score an order for fraud risk
     *
     * @param array $context Order/customer context data
     * @return RiskScore The persisted risk score record
     */
    public function score(array $context): RiskScore
    {
        $signals = [];
        $totalPoints = 0;

        // Run each rule and collect signals
        foreach ($this->rules as $rule) {
            if (!$rule instanceof RuleInterface) {
                continue;
            }

            try {
                $result = $rule->evaluate($context);
                if ($result['points'] > 0) {
                    $signals[] = $result;
                    $totalPoints += $result['points'];
                }
            } catch (\Exception $e) {
                $this->logger->error(sprintf(
                    '[FRAUD_SCORER] Rule %s failed: %s',
                    $rule->getName(),
                    $e->getMessage()
                ));
            }
        }

        // Cap score at 100
        $finalScore = min($totalPoints, 100);

        // Determine action based on thresholds
        $action = $this->determineAction($finalScore);

        // Create and save RiskScore record
        $riskScore = $this->riskScoreFactory->create();
        $riskScore->setEntityType($context['entity_type'] ?? 'order');
        $riskScore->setEntityId((int)($context['entity_id'] ?? 0));
        $riskScore->setScore($finalScore);
        $riskScore->setSignals(json_encode($signals) ?: '[]');
        $riskScore->setActionTaken($action);
        $riskScore->setCustomerId((int)($context['customer_id'] ?? 0) ?: null);
        $riskScore->setOrderIncrementId($context['order_increment_id'] ?? null);
        $riskScore->save();

        // Create incident if score exceeds alert threshold
        if ($finalScore >= $this->settings->getAlertThreshold()) {
            $this->createIncident($riskScore, $signals, $context);
        }

        $this->logger->info(sprintf(
            '[FRAUD_SCORER] Score: %d | Action: %s | Entity: %s #%s | Signals: %d',
            $finalScore,
            $action,
            $context['entity_type'] ?? 'order',
            $context['entity_id'] ?? '?',
            count($signals)
        ));

        return $riskScore;
    }

    /**
     * Determine action based on score and thresholds
     *
     * @param int $score Risk score (0-100)
     * @return string Action to take (none/alert/hold/block)
     */
    private function determineAction(int $score): string
    {
        if ($score >= $this->settings->getAutoBlockThreshold()) {
            return 'block';
        }

        if ($score >= $this->settings->getAutoHoldThreshold()) {
            return 'hold';
        }

        if ($score >= $this->settings->getAlertThreshold()) {
            return 'alert';
        }

        return 'none';
    }

    /**
     * Create a fraud incident record
     *
     * @param RiskScore $riskScore The risk score record
     * @param array $signals Risk signals that triggered the incident
     * @param array $context Original scoring context
     * @return void
     */
    private function createIncident(RiskScore $riskScore, array $signals, array $context): void
    {
        try {
            // Determine incident type from highest-scoring signal
            $topSignal = $this->getTopSignal($signals);
            $incidentType = $this->mapRuleToIncidentType($topSignal['rule'] ?? 'unknown');
            $severity = $this->scoreSeverity($riskScore->getScore());

            $incident = $this->incidentFactory->create();
            $incident->setScoreId((int)$riskScore->getScoreId());
            $incident->setCustomerId($riskScore->getCustomerId());
            $incident->setOrderIncrementId($riskScore->getOrderIncrementId());
            $incident->setIncidentType($incidentType);
            $incident->setSeverity($severity);
            $incident->setStatus('open');
            $incident->setDescription($this->buildDescription($signals, $context));
            $incident->setEvidence(json_encode([
                'signals' => $signals,
                'context' => array_diff_key($context, array_flip(['customer_password'])),
            ]) ?: '{}');

            // AI analysis if enabled
            if ($this->settings->isAiEnabled()) {
                $aiAnalysis = $this->getAiAnalysis($signals, $context);
                $incident->setAiAnalysis($aiAnalysis);
            }

            $incident->save();

            $this->logger->warning(sprintf(
                '[FRAUD_INCIDENT] Created incident #%d | Type: %s | Severity: %s | Score: %d',
                $incident->getIncidentId(),
                $incidentType,
                $severity,
                $riskScore->getScore()
            ));
        } catch (\Exception $e) {
            $this->logger->error('[FRAUD_INCIDENT] Failed to create incident: ' . $e->getMessage());
        }
    }

    /**
     * Get the highest-scoring signal
     *
     * @param array $signals Risk signals array
     * @return array Top signal with highest points
     */
    private function getTopSignal(array $signals): array
    {
        usort($signals, fn($a, $b) => ($b['points'] ?? 0) - ($a['points'] ?? 0));
        return $signals[0] ?? ['rule' => 'unknown', 'points' => 0, 'reason' => ''];
    }

    /**
     * Map rule name to incident type
     *
     * @param string $rule Rule name
     * @return string Incident type
     */
    private function mapRuleToIncidentType(string $rule): string
    {
        return match ($rule) {
            'identity_cluster' => 'multi_account',
            'velocity' => 'velocity_spike',
            'geo_mismatch' => 'geo_mismatch',
            'cod_high_risk' => 'cod_fraud',
            'phone_pattern' => 'suspicious_phone',
            'account_age' => 'new_account_fraud',
            default => 'unknown'
        };
    }

    /**
     * Determine severity from score
     *
     * @param int $score Risk score (0-100)
     * @return string Severity level
     */
    private function scoreSeverity(int $score): string
    {
        if ($score >= 90) {
            return 'critical';
        }
        if ($score >= 70) {
            return 'high';
        }
        if ($score >= 50) {
            return 'medium';
        }
        return 'low';
    }

    /**
     * Build human-readable incident description
     *
     * @param array $signals Risk signals
     * @param array $context Scoring context
     * @return string Description text
     */
    private function buildDescription(array $signals, array $context): string
    {
        $parts = [];
        foreach ($signals as $signal) {
            if (!empty($signal['reason'])) {
                $parts[] = $signal['reason'];
            }
        }

        $entity = ($context['entity_type'] ?? 'order') . ' #' . ($context['order_increment_id'] ?? $context['entity_id'] ?? '?');
        return sprintf("Fraud detected on %s: %s", $entity, implode('. ', $parts));
    }

    /**
     * Get AI analysis for the incident
     *
     * @param array $signals Risk signals
     * @param array $context Scoring context
     * @return string AI-generated analysis
     */
    private function getAiAnalysis(array $signals, array $context): string
    {
        try {
            $prompt = $this->buildAiPrompt($signals, $context);
            $client = $this->aiClientFactory->create();
            return $client->analyze($prompt);
        } catch (\Exception $e) {
            $this->logger->error('[FRAUD_AI] Analysis failed: ' . $e->getMessage());
            return '';
        }
    }

    /**
     * Build AI analysis prompt
     *
     * @param array $signals Risk signals
     * @param array $context Scoring context
     * @return string Prompt for AI analysis
     */
    private function buildAiPrompt(array $signals, array $context): string
    {
        $signalText = '';
        $totalPoints = 0;
        foreach ($signals as $signal) {
            $signalText .= sprintf("  - [%s] %s (+%d pts)\n", $signal['rule'], $signal['reason'], $signal['points']);
            $totalPoints += $signal['points'];
        }

        $currency        = $context['order_currency_code'] ?? 'USD';
        $orderTotal      = isset($context['grand_total']) ? number_format((float)$context['grand_total'], 2) . ' ' . $currency : 'unknown';
        $paymentMethod   = $context['payment_method'] ?? 'unknown';
        $accountCountry  = $context['account_country'] ?: 'unknown';
        $shippingCountry = $context['shipping_country'] ?: 'unknown';
        $prevOrders      = isset($context['previous_order_count']) ? (int)$context['previous_order_count'] : 'unknown';

        // Use pre-computed account_age_days from plugin context (avoids duplicate DateTime work)
        $accountAgeDays = $context['account_age_days'] ?? null;
        $accountAge = is_numeric($accountAgeDays) ? $accountAgeDays . ' days' : 'unknown';

        return <<<PROMPT
You are a fraud analyst for a MENA e-commerce platform. Analyze the following fraud incident and provide a structured assessment. Be factual, concise, and avoid speculation.

=== ORDER DETAILS ===
Order ID        : {$context['order_increment_id']}
Order Total     : {$orderTotal}
Payment         : {$paymentMethod}
Customer Email  : {$context['customer_email']}
Account Age     : {$accountAge}
Previous Orders : {$prevOrders}
Account Country : {$accountCountry}
Shipping Country: {$shippingCountry}

=== RISK SIGNALS DETECTED (Total: {$totalPoints} points) ===
{$signalText}
=== ANALYSIS REQUIRED ===
1. VERDICT: Is this fraud, suspicious, or a false positive? (1 sentence)
2. PATTERN: Which fraud pattern does this match? (multi-account, account takeover, COD abuse, etc.)
3. IMMEDIATE ACTION: What should the operations team do right now?
4. PREVENTION: One specific system change to prevent recurrence.

Keep total response under 180 words. No markdown formatting.
PROMPT;
    }
}
