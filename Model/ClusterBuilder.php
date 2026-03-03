<?php
/**
 * Cluster Builder - Identity graph construction
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model;

use Minsar\FraudSentinel\Model\ResourceModel\Cluster\CollectionFactory as ClusterCollectionFactory;
use Psr\Log\LoggerInterface;

/**
 * Cluster Builder
 *
 * Builds and maintains the identity graph that links phone numbers,
 * email addresses, and physical addresses to detect multi-account fraud.
 * Each cluster represents a group of potentially related accounts.
 *
 * All public methods are fully wrapped in try-catch so that cluster
 * write failures never propagate to disrupt order placement.
 */
class ClusterBuilder
{
    /**
     * Constructor
     *
     * @param ClusterFactory $clusterFactory Cluster model factory
     * @param ClusterCollectionFactory $clusterCollectionFactory Cluster collection factory
     * @param LoggerInterface $logger Logger instance
     */
    public function __construct(
        private readonly ClusterFactory $clusterFactory,
        private readonly ClusterCollectionFactory $clusterCollectionFactory,
        private readonly LoggerInterface $logger
    ) {}

    /**
     * Add or update a phone-based identity cluster
     *
     * Links a phone number to an email and customer ID. Creates a new cluster
     * if none exists for this phone number, otherwise updates the existing one.
     * Risk level is recalculated based on total linked entity counts.
     *
     * @param string $phone Phone number (used as cluster key)
     * @param string $email Customer email to link
     * @param int $customerId Customer ID to link
     * @param string|null $orderId Order increment ID (optional)
     * @return Cluster The updated or created cluster model
     */
    public function addPhoneCluster(string $phone, string $email, int $customerId, ?string $orderId = null): Cluster
    {
        try {
            $clusterKey = $this->generateKey('phone', $phone);
            $cluster    = $this->findOrCreateCluster($clusterKey, 'phone');

            $cluster->setPhone($phone);
            $this->appendToJsonField($cluster, 'linked_emails', $email);
            $this->appendToJsonField($cluster, 'linked_customer_ids', (string)$customerId);

            if ($orderId) {
                $this->appendToJsonField($cluster, 'linked_order_ids', $orderId);
                $cluster->setOrderCount((int)$cluster->getOrderCount() + 1);
            }

            $cluster->setLastSeenAt((new \DateTime('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s'));
            $this->updateRiskLevel($cluster);

            try {
                $cluster->save();

                $emailCount    = count($this->decodeJsonArray($cluster->getLinkedEmails()));
                $customerCount = count($this->decodeJsonArray($cluster->getLinkedCustomerIds()));

                $this->logger->info(sprintf(
                    '[CLUSTER] Phone cluster saved: %s | Risk: %s | Emails: %d | Customers: %d',
                    $phone,
                    $cluster->getRiskLevel(),
                    $emailCount,
                    $customerCount
                ));
            } catch (\Exception $e) {
                // Log the save failure but do not propagate — clustering is best-effort
                $this->logger->error(sprintf(
                    '[CLUSTER] Failed to save phone cluster for %s: %s',
                    $phone,
                    $e->getMessage()
                ));
            }

            return $cluster;

        } catch (\Exception $e) {
            $this->logger->error(sprintf(
                '[CLUSTER] addPhoneCluster failed for phone %s: %s',
                $phone,
                $e->getMessage()
            ));
            // Return an empty cluster model so callers always receive the expected type
            return $this->clusterFactory->create();
        }
    }

    /**
     * Add or update an address-based identity cluster
     *
     * Links a shipping address (hashed for privacy) to a customer and order.
     * Creates a new cluster if none exists for this address, otherwise updates it.
     * Risk level is recalculated based on total linked entity counts.
     *
     * @param string $addressString Full address string (will be SHA-256 hashed)
     * @param string $email Customer email to link
     * @param int $customerId Customer ID to link
     * @param string|null $orderId Order increment ID (optional)
     * @return Cluster The updated or created cluster model
     */
    public function addAddressCluster(string $addressString, string $email, int $customerId, ?string $orderId = null): Cluster
    {
        try {
            $addressHash = hash('sha256', strtolower(trim($addressString)));
            $clusterKey  = $this->generateKey('address', $addressHash);
            $cluster     = $this->findOrCreateCluster($clusterKey, 'address');

            $cluster->setAddressHash($addressHash);
            $this->appendToJsonField($cluster, 'linked_emails', $email);
            $this->appendToJsonField($cluster, 'linked_customer_ids', (string)$customerId);

            if ($orderId) {
                $this->appendToJsonField($cluster, 'linked_order_ids', $orderId);
                $cluster->setOrderCount((int)$cluster->getOrderCount() + 1);
            }

            $cluster->setLastSeenAt((new \DateTime('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s'));
            $this->updateRiskLevel($cluster);

            try {
                $cluster->save();

                $emailCount    = count($this->decodeJsonArray($cluster->getLinkedEmails()));
                $customerCount = count($this->decodeJsonArray($cluster->getLinkedCustomerIds()));

                $this->logger->info(sprintf(
                    '[CLUSTER] Address cluster saved: %s | Risk: %s | Emails: %d | Customers: %d',
                    substr($addressHash, 0, 12) . '...',
                    $cluster->getRiskLevel(),
                    $emailCount,
                    $customerCount
                ));
            } catch (\Exception $e) {
                // Log the save failure but do not propagate — clustering is best-effort
                $this->logger->error(sprintf(
                    '[CLUSTER] Failed to save address cluster for hash %s: %s',
                    substr($addressHash, 0, 12),
                    $e->getMessage()
                ));
            }

            return $cluster;

        } catch (\Exception $e) {
            $this->logger->error(sprintf(
                '[CLUSTER] addAddressCluster failed: %s',
                $e->getMessage()
            ));
            // Return an empty cluster model so callers always receive the expected type
            return $this->clusterFactory->create();
        }
    }

    /**
     * Generate a unique cluster key from type and value
     *
     * Uses SHA-256 so the key length is always consistent regardless of input.
     *
     * @param string $type Cluster type (phone, address)
     * @param string $value Identifier value
     * @return string SHA-256 hex hash
     */
    private function generateKey(string $type, string $value): string
    {
        return hash('sha256', $type . ':' . strtolower(trim($value)));
    }

    /**
     * Find an existing cluster or create a new empty one
     *
     * Queries by cluster_key (unique SHA-256 hash). If no match is found,
     * returns a new unsaved model with sensible defaults.
     *
     * @param string $clusterKey Unique cluster key
     * @param string $type Cluster type (phone, address)
     * @return Cluster Existing or new cluster model
     */
    private function findOrCreateCluster(string $clusterKey, string $type): Cluster
    {
        $collection = $this->clusterCollectionFactory->create();
        $collection->addFieldToFilter('cluster_key', $clusterKey);
        $collection->setPageSize(1);

        $existing = $collection->getFirstItem();
        if ($existing->getId()) {
            return $existing;
        }

        // Create a new cluster with empty JSON arrays ready for population
        $cluster = $this->clusterFactory->create();
        $cluster->setClusterKey($clusterKey);
        $cluster->setClusterType($type);
        $cluster->setLinkedEmails('[]');
        $cluster->setLinkedCustomerIds('[]');
        $cluster->setLinkedOrderIds('[]');
        $cluster->setOrderCount(0);
        $cluster->setRiskLevel('low');

        return $cluster;
    }

    /**
     * Append a unique value to a JSON array stored in a cluster field
     *
     * Uses magic getter/setter derived from the field name convention:
     * linked_emails → getLinkedEmails() / setLinkedEmails()
     *
     * Handles corrupted JSON by resetting to an empty array and logging a warning.
     * If any step fails the field is left unchanged so the cluster is still saved.
     *
     * @param Cluster $cluster Cluster model to update
     * @param string $field DB column name (e.g. linked_emails, linked_customer_ids)
     * @param string $value Value to append (duplicates are silently skipped)
     * @return void
     */
    private function appendToJsonField(Cluster $cluster, string $field, string $value): void
    {
        try {
            // Derive camelCase getter/setter from snake_case field name
            $methodSuffix = str_replace('_', '', ucwords($field, '_'));
            $getter = 'get' . $methodSuffix;
            $setter = 'set' . $methodSuffix;

            $rawJson = $cluster->$getter() ?: '[]';
            $current = $this->decodeJsonArray($rawJson);

            // Warn and reset if stored data was corrupted JSON
            if ($current === null) {
                $this->logger->warning(sprintf(
                    '[CLUSTER] Corrupted JSON in field %s — resetting to empty array. Raw: %s',
                    $field,
                    substr($rawJson, 0, 100)
                ));
                $current = [];
            }

            // Only append if value is not already present (de-duplicate)
            if (!in_array($value, $current, true)) {
                $current[] = $value;
            }

            $encoded = json_encode(array_values($current));
            if ($encoded === false) {
                $this->logger->warning(sprintf(
                    '[CLUSTER] json_encode failed for field %s — value not appended',
                    $field
                ));
                return;
            }

            $cluster->$setter($encoded);

        } catch (\Exception $e) {
            $this->logger->error(sprintf(
                '[CLUSTER] appendToJsonField failed for field %s: %s',
                $field,
                $e->getMessage()
            ));
        }
    }

    /**
     * Update cluster risk level based on linked entity counts
     *
     * Thresholds are based on observed fraud patterns:
     * - 2 entities → medium risk (possible but could be family sharing)
     * - 3 entities → high risk (very unusual, warrants investigation)
     * - 5+ entities → critical risk (definite fraud pattern)
     *
     * @param Cluster $cluster Cluster model to update in-place
     * @return void
     */
    private function updateRiskLevel(Cluster $cluster): void
    {
        try {
            $emailCount    = count($this->decodeJsonArray($cluster->getLinkedEmails()) ?? []);
            $customerCount = count($this->decodeJsonArray($cluster->getLinkedCustomerIds()) ?? []);
            $maxCount      = max($emailCount, $customerCount);

            if ($maxCount >= 5) {
                $cluster->setRiskLevel('critical');
            } elseif ($maxCount >= 3) {
                $cluster->setRiskLevel('high');
            } elseif ($maxCount >= 2) {
                $cluster->setRiskLevel('medium');
            } else {
                $cluster->setRiskLevel('low');
            }
        } catch (\Exception $e) {
            $this->logger->error('[CLUSTER] updateRiskLevel failed: ' . $e->getMessage());
        }
    }

    /**
     * Safely decode a JSON array string
     *
     * Returns an empty array if the input is empty or null.
     * Returns null (signals corruption) if the JSON is non-empty but invalid.
     *
     * @param string|null $json JSON-encoded array string
     * @return array|null Decoded array, empty array, or null if corrupted
     */
    private function decodeJsonArray(?string $json): ?array
    {
        if ($json === null || $json === '' || $json === 'null') {
            return [];
        }

        $decoded = json_decode($json, true);

        // json_decode returns null for invalid JSON (not just for "null" literals)
        if (!is_array($decoded)) {
            return null;
        }

        return $decoded;
    }
}
