<?php
/**
 * Velocity Risk Rule
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model\Rule;

use Minsar\FraudSentinel\Api\RuleInterface;
use Minsar\FraudSentinel\Model\ResourceModel\VelocityLog\CollectionFactory;
use Psr\Log\LoggerInterface;

/**
 * Velocity Rule
 *
 * Detects burst activity from the same identifier (email, phone, IP address)
 * within a rolling one-hour window. Queries the velocity log table that is
 * written to by CustomerRegisterObserver and OrderPlaceAfterObserver.
 *
 * This would have caught the DDoS OTP attack (13,653 fake accounts in hours).
 *
 * Scoring:
 * - 5–9 events in 1 hour  → +20 points (elevated)
 * - 10–19 events in 1 hour → +35 points (high)
 * - 20+ events in 1 hour  → +50 points (extreme / DDoS-level)
 *
 * All DB operations are individually wrapped in try-catch so a database
 * failure for one identifier type does not prevent checking others.
 */
class VelocityRule implements RuleInterface
{
    /**
     * Constructor
     *
     * @param CollectionFactory $velocityCollectionFactory VelocityLog collection factory
     * @param LoggerInterface $logger Logger instance
     */
    public function __construct(
        private readonly CollectionFactory $velocityCollectionFactory,
        private readonly LoggerInterface $logger
    ) {}

    /**
     * Evaluate velocity risk across all available identifiers
     *
     * Checks email, phone, and IP address independently and uses the
     * highest event count found across all identifiers.
     *
     * @param array $context Must contain 'customer_email' and/or 'phone', 'ip_address'
     * @return array{points: int, reason: string, rule: string}
     */
    public function evaluate(array $context): array
    {
        $maxCount      = 0;
        $identifierUsed = '';

        // All identifier types to check (null values are safely skipped)
        $identifiers = [
            'email' => $context['customer_email'] ?? null,
            'phone' => $context['phone'] ?? null,
            'ip'    => $context['ip_address'] ?? null,
        ];

        // Rolling window: events recorded within the last hour (UTC to match DB CURRENT_TIMESTAMP)
        $oneHourAgo = (new \DateTime('-1 hour', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        foreach ($identifiers as $type => $value) {
            if (!$value) {
                continue;
            }

            try {
                $collection = $this->velocityCollectionFactory->create();
                $collection->addFieldToFilter('identifier_type', $type);
                $collection->addFieldToFilter('identifier_value', $value);
                $collection->addFieldToFilter('window_start', ['gteq' => $oneHourAgo]);

                $totalCount = 0;
                foreach ($collection as $log) {
                    $totalCount += (int)$log->getEventCount();
                }

                // Log when elevated activity is detected — mask identifier to protect PII
                if ($totalCount >= 5) {
                    $this->logger->info(sprintf(
                        '[VELOCITY] Elevated activity detected: %s=%s | %d events in last hour',
                        $type,
                        $this->maskIdentifier($value),
                        $totalCount
                    ));
                }

                if ($totalCount > $maxCount) {
                    $maxCount       = $totalCount;
                    $identifierUsed = $type;
                }

            } catch (\Exception $e) {
                // Log the DB failure — only log identifier type, not value, to protect PII
                $this->logger->error(sprintf(
                    '[VELOCITY] Failed to query velocity log for type=%s: %s',
                    $type,
                    $e->getMessage()
                ));
            }
        }

        // Return score based on the highest event count found
        if ($maxCount >= 20) {
            return [
                'points' => 50,
                'reason' => sprintf('%d events from same %s in last hour (extreme velocity)', $maxCount, $identifierUsed),
                'rule'   => $this->getName(),
            ];
        }

        if ($maxCount >= 10) {
            return [
                'points' => 35,
                'reason' => sprintf('%d events from same %s in last hour (high velocity)', $maxCount, $identifierUsed),
                'rule'   => $this->getName(),
            ];
        }

        if ($maxCount >= 5) {
            return [
                'points' => 20,
                'reason' => sprintf('%d events from same %s in last hour (elevated velocity)', $maxCount, $identifierUsed),
                'rule'   => $this->getName(),
            ];
        }

        return ['points' => 0, 'reason' => '', 'rule' => $this->getName()];
    }

    /**
     * Get rule name
     *
     * @return string
     */
    public function getName(): string
    {
        return 'velocity';
    }

    /**
     * Mask an identifier value to protect PII in logs
     *
     * Email: user@example.com → us***@example.com
     * Phone/IP: +971501234567 → +97*******567
     *
     * @param string $value Raw identifier value
     * @return string Masked value safe for logging
     */
    private function maskIdentifier(string $value): string
    {
        // Email masking: preserve domain, mask local-part after first 2 chars
        if (str_contains($value, '@')) {
            $parts = explode('@', $value, 2);
            $local = $parts[0];
            $domain = $parts[1];
            $maskedLocal = mb_substr($local, 0, 2) . str_repeat('*', max(3, mb_strlen($local) - 2));
            return $maskedLocal . '@' . $domain;
        }

        // Phone/IP masking: keep first 3 and last 3 characters
        $len = mb_strlen($value);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }
        return mb_substr($value, 0, 3) . str_repeat('*', $len - 6) . mb_substr($value, -3);
    }
}
