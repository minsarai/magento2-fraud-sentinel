<?php
/**
 * Velocity Cleanup Cron Job
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Cron;

use Magento\Framework\App\ResourceConnection;
use Minsar\FraudSentinel\Model\Settings;
use Psr\Log\LoggerInterface;

/**
 * Velocity Cleanup Cron
 *
 * Runs daily at 3 AM to clean up old velocity logs and resolved incidents.
 * Keeps the database lean based on retention_days configuration.
 */
class VelocityCleanup
{
    /**
     * Constructor
     *
     * @param ResourceConnection $resourceConnection Database resource connection
     * @param Settings $settings Module configuration
     * @param LoggerInterface $logger Logger instance
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly Settings $settings,
        private readonly LoggerInterface $logger
    ) {}

    /**
     * Execute cleanup
     *
     * @return void
     */
    public function execute(): void
    {
        if (!$this->settings->isEnabled()) {
            return;
        }

        $retentionDays = $this->settings->getRetentionDays();
        $cutoffDate = (new \DateTime("-{$retentionDays} days", new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        $this->logger->info(sprintf(
            '[FRAUD_CLEANUP] Starting cleanup. Retention: %d days. Cutoff: %s',
            $retentionDays,
            $cutoffDate
        ));

        try {
            $connection = $this->resourceConnection->getConnection();

            // Clean velocity logs (older than 7 days regardless of retention)
            $velocityCutoff = (new \DateTime('-7 days', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
            $velocityDeleted = $connection->delete(
                $this->resourceConnection->getTableName('minsar_fraud_velocity_log'),
                ['created_at < ?' => $velocityCutoff]
            );

            // Clean resolved/false_positive incidents older than retention
            $incidentDeleted = $connection->delete(
                $this->resourceConnection->getTableName('minsar_fraud_incident'),
                [
                    'created_at < ?' => $cutoffDate,
                    'status IN (?)' => ['resolved', 'false_positive'],
                ]
            );

            $this->logger->info(sprintf(
                '[FRAUD_CLEANUP] Complete. Velocity logs: %d deleted. Incidents: %d deleted.',
                $velocityDeleted,
                $incidentDeleted
            ));
        } catch (\Exception $e) {
            $this->logger->error('[FRAUD_CLEANUP] Cleanup failed: ' . $e->getMessage());
        }
    }
}
