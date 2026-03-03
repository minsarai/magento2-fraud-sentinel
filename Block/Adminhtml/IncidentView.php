<?php
/**
 * Incident View Block
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Minsar\FraudSentinel\Model\IncidentFactory;
use Minsar\FraudSentinel\Model\ResourceModel\RiskScore\CollectionFactory as ScoreCollectionFactory;

/**
 * Incident detail view block
 */
class IncidentView extends Template
{
    /**
     * Constructor
     *
     * @param Context $context Block context
     * @param IncidentFactory $incidentFactory Incident model factory
     * @param ScoreCollectionFactory $scoreCollectionFactory Score collection factory
     * @param array $data Additional data
     */
    public function __construct(
        Context $context,
        private readonly IncidentFactory $incidentFactory,
        private readonly ScoreCollectionFactory $scoreCollectionFactory,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Get the current incident
     *
     * @return \Minsar\FraudSentinel\Model\Incident|null
     */
    public function getIncident(): ?\Minsar\FraudSentinel\Model\Incident
    {
        $id = (int)$this->getRequest()->getParam('id');
        if (!$id) {
            return null;
        }

        $incident = $this->incidentFactory->create();
        $incident->load($id);

        return $incident->getId() ? $incident : null;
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

    /**
     * Get back URL
     *
     * @return string
     */
    public function getBackUrl(): string
    {
        return $this->getUrl('fraudsentinel/incidents/index');
    }
}
