<?php
/**
 * Dashboard Block
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Minsar\FraudSentinel\Model\ResourceModel\Cluster\CollectionFactory as ClusterCollectionFactory;
use Minsar\FraudSentinel\Model\ResourceModel\Incident\CollectionFactory as IncidentCollectionFactory;
use Minsar\FraudSentinel\Model\ResourceModel\RiskScore\CollectionFactory as ScoreCollectionFactory;

/**
 * Dashboard block - provides data for the admin dashboard template
 *
 * All collection queries are memoized per request so that calling a method
 * multiple times from the template never issues more than one DB query.
 */
class Dashboard extends Template
{
    /** @var int|null Memoized open incident count */
    private ?int $openIncidentCount = null;

    /** @var int|null Memoized critical incident count */
    private ?int $criticalIncidentCount = null;

    /** @var int|null Memoized high-risk cluster count */
    private ?int $highRiskClusterCount = null;

    /** @var float|null Memoized today average score */
    private ?float $todayAverageScore = null;

    /** @var int|null Memoized orders blocked today */
    private ?int $ordersBlockedToday = null;

    /**
     * Constructor
     *
     * @param Context $context Block context
     * @param IncidentCollectionFactory $incidentCollectionFactory Incident collection factory
     * @param ClusterCollectionFactory $clusterCollectionFactory Cluster collection factory
     * @param ScoreCollectionFactory $scoreCollectionFactory Score collection factory
     * @param array $data Additional data
     */
    public function __construct(
        Context $context,
        private readonly IncidentCollectionFactory $incidentCollectionFactory,
        private readonly ClusterCollectionFactory $clusterCollectionFactory,
        private readonly ScoreCollectionFactory $scoreCollectionFactory,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Get count of open incidents
     *
     * @return int
     */
    public function getOpenIncidentCount(): int
    {
        if ($this->openIncidentCount === null) {
            $collection = $this->incidentCollectionFactory->create();
            $collection->addFieldToFilter('status', ['in' => ['open', 'investigating']]);
            $this->openIncidentCount = (int)$collection->getSize();
        }
        return $this->openIncidentCount;
    }

    /**
     * Get count of critical incidents
     *
     * @return int
     */
    public function getCriticalIncidentCount(): int
    {
        if ($this->criticalIncidentCount === null) {
            $collection = $this->incidentCollectionFactory->create();
            $collection->addFieldToFilter('status', 'open');
            $collection->addFieldToFilter('severity', 'critical');
            $this->criticalIncidentCount = (int)$collection->getSize();
        }
        return $this->criticalIncidentCount;
    }

    /**
     * Get count of high-risk clusters
     *
     * @return int
     */
    public function getHighRiskClusterCount(): int
    {
        if ($this->highRiskClusterCount === null) {
            $collection = $this->clusterCollectionFactory->create();
            $collection->addFieldToFilter('risk_level', ['in' => ['high', 'critical']]);
            $this->highRiskClusterCount = (int)$collection->getSize();
        }
        return $this->highRiskClusterCount;
    }

    /**
     * Get recent incidents (last 10)
     *
     * @return \Minsar\FraudSentinel\Model\ResourceModel\Incident\Collection
     */
    public function getRecentIncidents()
    {
        $collection = $this->incidentCollectionFactory->create();
        $collection->setOrder('created_at', 'DESC');
        $collection->setPageSize(10);
        return $collection;
    }

    /**
     * Get average risk score for today
     *
     * @return float
     */
    public function getTodayAverageScore(): float
    {
        if ($this->todayAverageScore === null) {
            $todayUtc = (new \DateTime('today', new \DateTimeZone('UTC')))->format('Y-m-d 00:00:00');
            $collection = $this->scoreCollectionFactory->create();
            $collection->addFieldToFilter('created_at', ['gteq' => $todayUtc]);
            $collection->addFieldToFilter('score', ['gt' => 0]);

            if ($collection->getSize() === 0) {
                $this->todayAverageScore = 0.0;
            } else {
                $totalScore = 0;
                foreach ($collection as $score) {
                    $totalScore += (int)$score->getScore();
                }
                $this->todayAverageScore = round($totalScore / $collection->getSize(), 1);
            }
        }
        return $this->todayAverageScore;
    }

    /**
     * Get orders blocked or held today
     *
     * @return int
     */
    public function getOrdersBlockedToday(): int
    {
        if ($this->ordersBlockedToday === null) {
            $todayUtc = (new \DateTime('today', new \DateTimeZone('UTC')))->format('Y-m-d 00:00:00');
            $collection = $this->scoreCollectionFactory->create();
            $collection->addFieldToFilter('created_at', ['gteq' => $todayUtc]);
            $collection->addFieldToFilter('action_taken', ['in' => ['hold', 'block']]);
            $this->ordersBlockedToday = (int)$collection->getSize();
        }
        return $this->ordersBlockedToday;
    }

    /**
     * Get incident view URL
     *
     * @return string
     */
    public function getIncidentViewUrl(): string
    {
        return $this->getUrl('fraudsentinel/incident/view');
    }

    /**
     * Get incidents list URL
     *
     * @return string
     */
    public function getIncidentsUrl(): string
    {
        return $this->getUrl('fraudsentinel/incidents/index');
    }

    /**
     * Get resolve URL
     *
     * @return string
     */
    public function getResolveUrl(): string
    {
        return $this->getUrl('fraudsentinel/incident/resolve');
    }
}
