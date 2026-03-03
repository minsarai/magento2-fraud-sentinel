<?php
/**
 * Identity Cluster Risk Rule
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model\Rule;

use Minsar\FraudSentinel\Api\RuleInterface;
use Minsar\FraudSentinel\Model\Cluster;
use Minsar\FraudSentinel\Model\ResourceModel\Cluster\CollectionFactory;
use Psr\Log\LoggerInterface;

/**
 * Identity Cluster Rule
 *
 * Detects when a phone number or shipping address is linked to multiple
 * accounts in the fraud cluster table built by ClusterBuilder.
 *
 * This would have caught Omar Bakir using 6+ email aliases with the same
 * phone number across 56 orders.
 *
 * Scoring (phone clusters — most reliable signal):
 * - Phone linked to 2 accounts  → +15 points
 * - Phone linked to 3+ accounts → +30 points
 * - Phone linked to 5+ accounts → +40 points (critical pattern)
 *
 * Scoring (address clusters — secondary signal):
 * - Address linked to 3+ customers → +25 points
 *
 * Maximum combined score is capped at 50 points.
 * All DB operations are wrapped in try-catch with logging.
 */
class IdentityClusterRule implements RuleInterface
{
    /**
     * Constructor
     *
     * @param CollectionFactory $clusterCollectionFactory Cluster collection factory
     * @param LoggerInterface $logger Logger instance
     */
    public function __construct(
        private readonly CollectionFactory $clusterCollectionFactory,
        private readonly LoggerInterface $logger
    ) {}

    /**
     * Evaluate identity cluster risk
     *
     * Looks up phone and address clusters independently and accumulates
     * points for each. Returns the highest combined risk found.
     *
     * @param array $context Must contain 'phone' and/or 'address_hash'
     * @return array{points: int, reason: string, rule: string}
     */
    public function evaluate(array $context): array
    {
        $points  = 0;
        $reasons = [];

        // Check phone cluster — strongest identity signal
        $phone = $context['phone'] ?? null;
        if ($phone) {
            try {
                $cluster = $this->findCluster('phone', $phone);

                if ($cluster !== null) {
                    $linkedEmails = $this->decodeJsonArray($cluster->getLinkedEmails());
                    $emailCount   = count($linkedEmails);

                    $maskedPhone = $this->maskPhone($phone);
                    if ($emailCount >= 5) {
                        $points += 40;
                        $reasons[] = sprintf(
                            'Phone %s linked to %d email accounts (critical pattern)',
                            $maskedPhone,
                            $emailCount
                        );
                        $this->logger->warning(sprintf(
                            '[IDENTITY_CLUSTER] CRITICAL — phone %s linked to %d accounts',
                            $maskedPhone,
                            $emailCount
                        ));
                    } elseif ($emailCount >= 3) {
                        $points += 30;
                        $reasons[] = sprintf('Phone %s linked to %d email accounts (high)', $maskedPhone, $emailCount);
                        $this->logger->info(sprintf(
                            '[IDENTITY_CLUSTER] HIGH — phone %s linked to %d accounts',
                            $maskedPhone,
                            $emailCount
                        ));
                    } elseif ($emailCount >= 2) {
                        $points += 15;
                        $reasons[] = sprintf('Phone %s linked to %d email accounts', $maskedPhone, $emailCount);
                        $this->logger->info(sprintf(
                            '[IDENTITY_CLUSTER] Phone %s linked to %d accounts',
                            $maskedPhone,
                            $emailCount
                        ));
                    }
                }

            } catch (\Exception $e) {
                // Log DB failure — no raw PII in error messages
                $this->logger->error(sprintf(
                    '[IDENTITY_CLUSTER] Failed to query phone cluster: %s',
                    $e->getMessage()
                ));
            }
        }

        // Check address cluster — secondary signal
        $addressHash = $context['address_hash'] ?? null;
        if ($addressHash) {
            try {
                $cluster = $this->findCluster('address', $addressHash);

                if ($cluster !== null) {
                    $linkedCustomers = $this->decodeJsonArray($cluster->getLinkedCustomerIds());
                    $customerCount   = count($linkedCustomers);

                    if ($customerCount >= 3) {
                        $points += 25;
                        $reasons[] = sprintf('Shipping address linked to %d different customers', $customerCount);
                        $this->logger->info(sprintf(
                            '[IDENTITY_CLUSTER] Address cluster with %d customers detected',
                            $customerCount
                        ));
                    }
                }

            } catch (\Exception $e) {
                // Log DB failure but still return whatever points were accumulated
                $this->logger->error(sprintf(
                    '[IDENTITY_CLUSTER] Failed to query address cluster: %s',
                    $e->getMessage()
                ));
            }
        }

        return [
            'points' => min($points, 50),
            'reason' => implode('; ', $reasons),
            'rule'   => $this->getName(),
        ];
    }

    /**
     * Find a cluster record by type and identifier value
     *
     * @param string $type Cluster type: 'phone' or 'address'
     * @param string $value Identifier value (phone number or address hash)
     * @return Cluster|null Matched cluster or null if none found
     */
    private function findCluster(string $type, string $value): ?Cluster
    {
        $collection = $this->clusterCollectionFactory->create();
        $collection->addFieldToFilter('cluster_type', $type);

        if ($type === 'phone') {
            $collection->addFieldToFilter('phone', $value);
        } else {
            $collection->addFieldToFilter('address_hash', $value);
        }

        $collection->setPageSize(1);
        $item = $collection->getFirstItem();

        return $item->getId() ? $item : null;
    }

    /**
     * Safely decode a JSON array string
     *
     * Returns an empty array for null, empty, or invalid JSON input so
     * callers can safely call count() without null checks.
     *
     * @param string|null $json JSON-encoded array string
     * @return array Decoded array or empty array on failure
     */
    private function decodeJsonArray(?string $json): array
    {
        if ($json === null || $json === '' || $json === 'null') {
            return [];
        }

        $decoded = json_decode($json, true);

        // json_decode returns null on invalid JSON — treat as empty
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Get rule name
     *
     * @return string
     */
    public function getName(): string
    {
        return 'identity_cluster';
    }

    /**
     * Mask a phone number for safe logging (protects PII)
     *
     * Example: +971501234567 → +97*******567
     *
     * @param string $phone Raw phone number
     * @return string Masked phone number
     */
    private function maskPhone(string $phone): string
    {
        $len = mb_strlen($phone);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }
        return mb_substr($phone, 0, 3) . str_repeat('*', $len - 6) . mb_substr($phone, -3);
    }
}
