<?php
/**
 * Fraud Scan CLI Command
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Console\Command;

use Minsar\FraudSentinel\Model\ResourceModel\Cluster\CollectionFactory as ClusterCollectionFactory;
use Minsar\FraudSentinel\Model\ResourceModel\Incident\CollectionFactory as IncidentCollectionFactory;
use Minsar\FraudSentinel\Model\ResourceModel\RiskScore\CollectionFactory as ScoreCollectionFactory;
use Minsar\FraudSentinel\Model\Settings;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Fraud Scan CLI Command
 *
 * Usage: bin/magento minsar:fraud:scan [--clusters] [--incidents] [--scores]
 * Displays current fraud detection status and recent activity.
 */
class ScanCommand extends Command
{
    /**
     * Constructor
     *
     * @param ClusterCollectionFactory $clusterCollectionFactory Cluster collection factory
     * @param IncidentCollectionFactory $incidentCollectionFactory Incident collection factory
     * @param ScoreCollectionFactory $scoreCollectionFactory Score collection factory
     * @param Settings $settings Module configuration
     */
    public function __construct(
        private readonly ClusterCollectionFactory $clusterCollectionFactory,
        private readonly IncidentCollectionFactory $incidentCollectionFactory,
        private readonly ScoreCollectionFactory $scoreCollectionFactory,
        private readonly Settings $settings
    ) {
        parent::__construct();
    }

    /**
     * Configure command
     *
     * @return void
     */
    protected function configure(): void
    {
        $this->setName('minsar:fraud:scan');
        $this->setDescription('Display Fraud Sentinel status and recent activity');
        $this->addOption('clusters', 'c', InputOption::VALUE_NONE, 'Show high-risk identity clusters');
        $this->addOption('incidents', 'i', InputOption::VALUE_NONE, 'Show open incidents');
        $this->addOption('scores', 's', InputOption::VALUE_NONE, 'Show recent risk scores');
    }

    /**
     * Execute command
     *
     * @param InputInterface $input Console input
     * @param OutputInterface $output Console output
     * @return int Exit code
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->settings->isEnabled()) {
            $output->writeln('<error>Fraud Sentinel is disabled. Enable it in admin config.</error>');
            return Command::FAILURE;
        }

        $output->writeln('');
        $output->writeln('<info>=== Fraud Sentinel Status ===</info>');
        $output->writeln('');

        $showAll = !$input->getOption('clusters')
            && !$input->getOption('incidents')
            && !$input->getOption('scores');

        if ($showAll || $input->getOption('incidents')) {
            $this->showIncidents($output);
        }

        if ($showAll || $input->getOption('clusters')) {
            $this->showClusters($output);
        }

        if ($showAll || $input->getOption('scores')) {
            $this->showScores($output);
        }

        return Command::SUCCESS;
    }

    /**
     * Display open incidents
     *
     * @param OutputInterface $output Console output
     * @return void
     */
    private function showIncidents(OutputInterface $output): void
    {
        $collection = $this->incidentCollectionFactory->create();
        $collection->addFieldToFilter('status', ['in' => ['open', 'investigating']]);
        $collection->setOrder('created_at', 'DESC');
        $collection->setPageSize(20);

        $output->writeln(sprintf('<comment>Open Incidents: %d</comment>', $collection->getSize()));

        if ($collection->getSize() > 0) {
            $table = new Table($output);
            $table->setHeaders(['ID', 'Type', 'Severity', 'Status', 'Order', 'Created']);

            foreach ($collection as $incident) {
                $table->addRow([
                    $incident->getIncidentId(),
                    $incident->getIncidentType(),
                    $incident->getSeverity(),
                    $incident->getStatus(),
                    $incident->getOrderIncrementId() ?: 'N/A',
                    $incident->getCreatedAt(),
                ]);
            }

            $table->render();
        }

        $output->writeln('');
    }

    /**
     * Display high-risk identity clusters
     *
     * @param OutputInterface $output Console output
     * @return void
     */
    private function showClusters(OutputInterface $output): void
    {
        $collection = $this->clusterCollectionFactory->create();
        $collection->addFieldToFilter('risk_level', ['in' => ['high', 'critical']]);
        $collection->setOrder('last_seen_at', 'DESC');
        $collection->setPageSize(20);

        $output->writeln(sprintf('<comment>High-Risk Clusters: %d</comment>', $collection->getSize()));

        if ($collection->getSize() > 0) {
            $table = new Table($output);
            $table->setHeaders(['ID', 'Type', 'Identifier', 'Emails', 'Orders', 'Risk', 'Last Seen']);

            foreach ($collection as $cluster) {
                $decodedEmails = json_decode($cluster->getLinkedEmails() ?: '[]', true);
                $emailCount = is_array($decodedEmails) ? count($decodedEmails) : 0;
                $identifier = $cluster->getPhone() ?: substr($cluster->getAddressHash() ?: '', 0, 12) . '...';

                $table->addRow([
                    $cluster->getClusterId(),
                    $cluster->getClusterType(),
                    $identifier,
                    $emailCount,
                    $cluster->getOrderCount(),
                    $cluster->getRiskLevel(),
                    $cluster->getLastSeenAt(),
                ]);
            }

            $table->render();
        }

        $output->writeln('');
    }

    /**
     * Display recent risk scores
     *
     * @param OutputInterface $output Console output
     * @return void
     */
    private function showScores(OutputInterface $output): void
    {
        $collection = $this->scoreCollectionFactory->create();
        $collection->addFieldToFilter('score', ['gt' => 0]);
        $collection->setOrder('created_at', 'DESC');
        $collection->setPageSize(20);

        $output->writeln(sprintf('<comment>Recent Risk Scores (non-zero): last 20</comment>'));

        if ($collection->getSize() > 0) {
            $table = new Table($output);
            $table->setHeaders(['ID', 'Entity', 'Order', 'Score', 'Action', 'Created']);

            foreach ($collection as $score) {
                $table->addRow([
                    $score->getScoreId(),
                    $score->getEntityType() . '#' . $score->getEntityId(),
                    $score->getOrderIncrementId() ?: 'N/A',
                    $score->getScore(),
                    $score->getActionTaken(),
                    $score->getCreatedAt(),
                ]);
            }

            $table->render();
        }

        $output->writeln('');
    }
}
