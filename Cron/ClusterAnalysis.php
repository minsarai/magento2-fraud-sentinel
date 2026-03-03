<?php
/**
 * Cluster Analysis Cron Job
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Cron;

use Minsar\FraudSentinel\Model\IncidentFactory;
use Minsar\FraudSentinel\Model\ResourceModel\Cluster\CollectionFactory as ClusterCollectionFactory;
use Minsar\FraudSentinel\Model\ResourceModel\Incident\CollectionFactory as IncidentCollectionFactory;
use Minsar\FraudSentinel\Model\Settings;
use Psr\Log\LoggerInterface;

/**
 * Cluster Analysis Cron
 *
 * Runs every 4 hours to scan identity clusters for suspicious patterns.
 * Creates incidents for clusters that have grown to high/critical risk.
 */
class ClusterAnalysis
{
    /**
     * Constructor
     *
     * @param ClusterCollectionFactory $clusterCollectionFactory Cluster collection factory
     * @param IncidentCollectionFactory $incidentCollectionFactory Incident collection factory
     * @param IncidentFactory $incidentFactory Incident model factory
     * @param Settings $settings Module configuration
     * @param LoggerInterface $logger Logger instance
     */
    public function __construct(
        private readonly ClusterCollectionFactory $clusterCollectionFactory,
        private readonly IncidentCollectionFactory $incidentCollectionFactory,
        private readonly IncidentFactory $incidentFactory,
        private readonly Settings $settings,
        private readonly LoggerInterface $logger
    ) {}

    /**
     * Execute cluster analysis
     *
     * @return void
     */
    public function execute(): void
    {
        if (!$this->settings->isEnabled()) {
            return;
        }

        $this->logger->info('[FRAUD_CRON] Starting cluster analysis');

        try {
            $collection = $this->clusterCollectionFactory->create();
            $collection->addFieldToFilter('risk_level', ['in' => ['high', 'critical']]);
            $collection->addFieldToFilter(
                'last_seen_at',
                ['gteq' => date('Y-m-d H:i:s', strtotime('-24 hours'))]
            );

            $incidentsCreated = 0;

            foreach ($collection as $cluster) {
                // Wrap each cluster independently so one failure does not stop the whole batch
                try {
                    $linkedEmails = json_decode($cluster->getLinkedEmails() ?: '[]', true);
                    // Treat corrupted JSON as empty array
                    $linkedEmails = is_array($linkedEmails) ? $linkedEmails : [];
                    $emailCount   = count($linkedEmails);

                    // Only create incidents for clusters with 3+ linked accounts
                    if ($emailCount < 3) {
                        continue;
                    }

                    // Skip if an open/investigating incident already exists for this cluster
                    if ($this->hasOpenIncident((int)$cluster->getClusterId())) {
                        $this->logger->info(sprintf(
                            '[FRAUD_CRON] Skipping cluster #%d — open incident already exists',
                            $cluster->getClusterId()
                        ));
                        continue;
                    }

                    $linkedCustomerIds = json_decode($cluster->getLinkedCustomerIds() ?: '[]', true);
                    $linkedCustomerIds = is_array($linkedCustomerIds) ? $linkedCustomerIds : [];

                    $incident = $this->incidentFactory->create();
                    $incident->setClusterId((int)$cluster->getClusterId());
                    $incident->setIncidentType('multi_account');
                    $incident->setSeverity($cluster->getRiskLevel());
                    $incident->setStatus('open');
                    $incident->setDescription(sprintf(
                        'Identity cluster detected: %s %s linked to %d email accounts (%s). Orders: %d.',
                        $cluster->getClusterType(),
                        $cluster->getPhone() ?: substr((string)$cluster->getAddressHash(), 0, 12) . '...',
                        $emailCount,
                        implode(', ', array_slice($linkedEmails, 0, 5)),
                        (int)$cluster->getOrderCount()
                    ));
                    $incident->setEvidence(json_encode([
                        'cluster_id'         => $cluster->getClusterId(),
                        'cluster_type'       => $cluster->getClusterType(),
                        'phone'              => $cluster->getPhone(),
                        'linked_emails'      => $linkedEmails,
                        'linked_customer_ids' => $linkedCustomerIds,
                        'order_count'        => (int)$cluster->getOrderCount(),
                    ]) ?: '{}');
                    $incident->save();
                    $incidentsCreated++;

                    $this->logger->warning(sprintf(
                        '[FRAUD_CRON] Incident created for cluster #%d | %d emails | Risk: %s',
                        $cluster->getClusterId(),
                        $emailCount,
                        $cluster->getRiskLevel()
                    ));

                } catch (\Exception $e) {
                    // Log failure for this cluster but continue processing remaining ones
                    $this->logger->error(sprintf(
                        '[FRAUD_CRON] Failed to process cluster #%d: %s',
                        $cluster->getClusterId(),
                        $e->getMessage()
                    ));
                }
            }

            $this->logger->info(sprintf(
                '[FRAUD_CRON] Cluster analysis complete. Incidents created: %d',
                $incidentsCreated
            ));
        } catch (\Exception $e) {
            $this->logger->error('[FRAUD_CRON] Cluster analysis failed: ' . $e->getMessage());
        }
    }

    /**
     * Check if an open or investigating incident already exists for a cluster
     *
     * @param int $clusterId Cluster ID to check
     * @return bool True if open incident exists
     */
    private function hasOpenIncident(int $clusterId): bool
    {
        $collection = $this->incidentCollectionFactory->create();
        $collection->addFieldToFilter('cluster_id', $clusterId);
        $collection->addFieldToFilter('status', ['in' => ['open', 'investigating']]);
        $collection->setPageSize(1);

        return $collection->getSize() > 0;
    }
}
