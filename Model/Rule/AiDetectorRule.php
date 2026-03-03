<?php
/**
 * AI Detector Rule
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model\Rule;

use Minsar\FraudSentinel\Api\RuleInterface;
use Minsar\FraudSentinel\Model\Ai\ClientFactory as AiClientFactory;
use Minsar\FraudSentinel\Model\Settings;
use Psr\Log\LoggerInterface;

/**
 * AI Detector Rule
 *
 * Uses a large language model (Gemini or GPT-4o-mini) as a first-class
 * fraud detection signal — not just a post-hoc explainer.
 *
 * Sends the full order context (items, totals, account age, geo data,
 * billing vs shipping match, order history) to the AI and asks it to
 * return a structured JSON risk assessment contributing 0–50 points
 * to the final score.
 *
 * This catches patterns that hard-coded rules cannot:
 * - Buying 10 iPhones on a brand-new account
 * - Unusual high-value item combinations
 * - Billing/shipping address anomalies
 * - First order with saved payment card at full price
 *
 * Scoring: 0 = no risk, 50 = AI is highly confident this is fraud.
 * The rule safely returns 0 points if AI is disabled, times out, or
 * returns an unparseable response — it will never block order placement.
 */
class AiDetectorRule implements RuleInterface
{
    /**
     * Constructor
     *
     * @param AiClientFactory $aiClientFactory AI client factory (Gemini/OpenAI)
     * @param Settings $settings Module configuration
     * @param LoggerInterface $logger Logger instance
     */
    public function __construct(
        private readonly AiClientFactory $aiClientFactory,
        private readonly Settings $settings,
        private readonly LoggerInterface $logger
    ) {}

    /**
     * Evaluate order fraud risk using AI
     *
     * Sends full order context to the configured LLM and parses its
     * structured JSON response. On any failure the rule returns 0 points
     * so that AI errors never block legitimate orders.
     *
     * @param array $context Full order context including items, account info, geo data
     * @return array{points: int, reason: string, rule: string}
     */
    public function evaluate(array $context): array
    {
        // Skip entirely if AI is disabled in admin configuration
        if (!$this->settings->isAiEnabled()) {
            return ['points' => 0, 'reason' => '', 'rule' => $this->getName()];
        }

        $orderId = $context['order_increment_id'] ?? 'unknown';

        try {
            $prompt = $this->buildDetectionPrompt($context);
            $client = $this->aiClientFactory->create();

            $this->logger->info(sprintf(
                '[AI_DETECTOR] Sending order %s to AI for fraud detection analysis',
                $orderId
            ));

            $rawResponse = $client->analyze($prompt);

            // Log full raw response for debugging (truncated for log readability)
            $this->logger->debug(sprintf(
                '[AI_DETECTOR] Raw AI response for order %s: %s',
                $orderId,
                substr($rawResponse, 0, 500)
            ));

            $result = $this->parseAiResponse($rawResponse);

            // If AI response could not be parsed, log and return safe 0
            if ($result === null) {
                $this->logger->warning(sprintf(
                    '[AI_DETECTOR] Could not parse JSON response for order %s. Raw: %s',
                    $orderId,
                    substr($rawResponse, 0, 300)
                ));
                return ['points' => 0, 'reason' => '', 'rule' => $this->getName()];
            }

            // Extract and clamp score to valid range 0-50
            $points  = (int)min(50, max(0, (int)($result['score'] ?? 0)));
            $verdict    = (string)($result['verdict'] ?? 'unknown');
            $confidence = (string)($result['confidence'] ?? 'low');
            $reason     = (string)($result['reason'] ?? '');
            $signals    = is_array($result['signals'] ?? null) ? $result['signals'] : [];

            $this->logger->info(sprintf(
                '[AI_DETECTOR] Order %s | Verdict: %s | Confidence: %s | Score: %d/50 | Reason: %s',
                $orderId,
                $verdict,
                $confidence,
                $points,
                $reason
            ));

            // If AI sees no risk, return cleanly without reason noise
            if ($points === 0) {
                return ['points' => 0, 'reason' => '', 'rule' => $this->getName()];
            }

            // Build a combined reason from main reason + up to 2 AI signals
            $allReasons = array_filter(
                array_merge(
                    !empty($reason) ? [$reason] : [],
                    array_slice($signals, 0, 2)
                )
            );

            return [
                'points' => $points,
                'reason' => sprintf(
                    'AI detection (%s confidence): %s',
                    $confidence,
                    implode('; ', $allReasons)
                ),
                'rule' => $this->getName(),
            ];

        } catch (\Exception $e) {
            // AI errors must never block order placement — log and return 0
            $this->logger->error(sprintf(
                '[AI_DETECTOR] Exception during evaluation for order %s: %s',
                $orderId,
                $e->getMessage()
            ));
            return ['points' => 0, 'reason' => '', 'rule' => $this->getName()];
        }
    }

    /**
     * Build the structured AI fraud detection prompt
     *
     * Instructs the model to return ONLY valid JSON so that the response
     * can be reliably parsed. All order data is formatted as plain text
     * sections to be unambiguous for the LLM.
     *
     * @param array $context Order context data from OrderPlaceBeforePlugin
     * @return string Prompt string
     */
    private function buildDetectionPrompt(array $context): string
    {
        // Resolve currency first — used in both item lines and order total
        $currency = $context['order_currency_code'] ?? 'USD';

        // Format ordered items as a readable list
        $itemsText = 'Not available';
        $items = $context['items'] ?? [];
        if (!empty($items) && is_array($items)) {
            $itemLines = [];
            foreach ($items as $item) {
                $itemLines[] = sprintf(
                    '  - %s (SKU: %s) x%.0f @ %.2f %s',
                    $item['name'] ?? 'Unknown',
                    $item['sku'] ?? '?',
                    $item['qty'] ?? 1,
                    $item['price'] ?? 0,
                    $currency
                );
            }
            $itemsText = "\n" . implode("\n", $itemLines);
        }

        $currency       = $context['order_currency_code'] ?? 'USD';
        $orderTotal     = isset($context['grand_total'])
            ? number_format((float)$context['grand_total'], 2) . ' ' . $currency
            : 'unknown';
        $accountAgeDays = $context['account_age_days'] ?? null;
        $accountAgeText = is_numeric($accountAgeDays) ? $accountAgeDays . ' days' : 'unknown';
        $prevOrders     = isset($context['previous_order_count'])
            ? (int)$context['previous_order_count']
            : 'unknown';
        $isGuest        = !empty($context['is_guest']) ? 'Yes (guest checkout)' : 'No (registered)';
        $paymentMethod  = $context['payment_method'] ?? 'unknown';
        $accountCountry = $context['account_country'] ?: 'unknown';
        $billingCountry = $context['billing_country'] ?? 'unknown';
        $shippingCountry = $context['shipping_country'] ?: 'unknown';
        $billingMatch   = isset($context['billing_matches_shipping'])
            ? ($context['billing_matches_shipping'] ? 'Yes' : 'No')
            : 'unknown';
        $customerEmail  = $context['customer_email'] ?? 'unknown';
        $orderId        = $context['order_increment_id'] ?? 'unknown';

        return <<<PROMPT
You are an automated fraud detection engine for a MENA e-commerce platform. Analyze the order below and return ONLY a valid JSON object — no markdown, no code blocks, no explanation outside the JSON.

=== ORDER ===
  ID              : {$orderId}
  Total           : {$orderTotal}
  Payment method  : {$paymentMethod}
  Guest checkout  : {$isGuest}
  Customer email  : {$customerEmail}

=== ACCOUNT HISTORY ===
  Account age     : {$accountAgeText}
  Previous orders : {$prevOrders}

=== ADDRESS ===
  Account country         : {$accountCountry}
  Billing country         : {$billingCountry}
  Shipping country        : {$shippingCountry}
  Billing = Shipping addr : {$billingMatch}

=== ITEMS ORDERED ==={$itemsText}

Return ONLY this JSON structure (no other text, no markdown):
{
  "score": <integer 0 to 50; 0 = no risk, 50 = definite fraud>,
  "verdict": "<fraud | suspicious | legitimate>",
  "confidence": "<high | medium | low>",
  "signals": ["<fraud signal 1>", "<fraud signal 2>"],
  "reason": "<one concise sentence summarizing the overall risk>"
}
PROMPT;
    }

    /**
     * Parse and validate the AI JSON response
     *
     * Handles cases where the model wraps the JSON in markdown code fences.
     * Returns null if the response cannot be parsed or is missing required fields.
     *
     * @param string $rawResponse Raw text returned by the AI client
     * @return array|null Parsed response array or null on failure
     */
    private function parseAiResponse(string $rawResponse): ?array
    {
        if (empty($rawResponse)) {
            return null;
        }

        try {
            // Strip markdown code fences that some models add around JSON
            $cleaned = preg_replace('/^```(?:json)?\s*/im', '', $rawResponse) ?? $rawResponse;
            $cleaned = preg_replace('/\s*```\s*$/im', '', $cleaned) ?? $cleaned;
            $cleaned = trim($cleaned);

            // Extract the first JSON object if AI added surrounding text
            if (preg_match('/\{.*\}/s', $cleaned, $matches)) {
                $cleaned = $matches[0];
            }

            // Use JSON_THROW_ON_ERROR so we get a catchable exception instead of false
            $decoded = json_decode($cleaned, true, 512, JSON_THROW_ON_ERROR);

        } catch (\JsonException $e) {
            $this->logger->warning('[AI_DETECTOR] JSON decode failed: ' . $e->getMessage());
            return null;
        } catch (\Exception $e) {
            $this->logger->warning('[AI_DETECTOR] Unexpected parse error: ' . $e->getMessage());
            return null;
        }

        // Require at minimum score and verdict for the response to be usable
        if (!isset($decoded['score']) || !isset($decoded['verdict'])) {
            $this->logger->warning('[AI_DETECTOR] AI response missing required fields (score/verdict)');
            return null;
        }

        return $decoded;
    }

    /**
     * Get rule name
     *
     * @return string
     */
    public function getName(): string
    {
        return 'ai_detector';
    }
}
