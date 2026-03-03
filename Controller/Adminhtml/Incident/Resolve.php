<?php
/**
 * Incident Resolve Controller
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Controller\Adminhtml\Incident;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Controller\Result\JsonFactory;
use Minsar\FraudSentinel\Model\IncidentFactory;

/**
 * AJAX controller for resolving fraud incidents
 */
class Resolve extends Action
{
    public const ADMIN_RESOURCE = 'Minsar_FraudSentinel::resolve';

    /**
     * Constructor
     *
     * @param Context $context Backend context
     * @param JsonFactory $resultJsonFactory JSON result factory
     * @param IncidentFactory $incidentFactory Incident model factory
     * @param Session $authSession Admin auth session
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly IncidentFactory $incidentFactory,
        private readonly Session $authSession
    ) {
        parent::__construct($context);
    }

    /**
     * Execute resolve action
     *
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        $result = $this->resultJsonFactory->create();
        $incidentId = (int)$this->getRequest()->getParam('id');
        $status = $this->getRequest()->getParam('status', 'resolved');

        if (!$incidentId) {
            return $result->setData(['success' => false, 'message' => 'Missing incident ID']);
        }

        // Whitelist allowed status transitions — never trust raw user input
        $allowedStatuses = ['resolved', 'false_positive', 'investigating'];
        if (!in_array($status, $allowedStatuses, true)) {
            return $result->setData(['success' => false, 'message' => 'Invalid status value']);
        }

        try {
            $incident = $this->incidentFactory->create();
            $incident->load($incidentId);

            if (!$incident->getId()) {
                return $result->setData(['success' => false, 'message' => 'Incident not found']);
            }

            $adminUser = $this->authSession->getUser();
            $adminName = $adminUser ? $adminUser->getUserName() : 'system';

            $resolvedAt = (new \DateTime('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');

            $incident->setStatus($status);
            $incident->setResolvedBy($adminName);
            $incident->setResolvedAt($resolvedAt);
            $incident->save();

            return $result->setData([
                'success' => true,
                'message' => sprintf('Incident #%d marked as %s', $incidentId, $status)
            ]);
        } catch (\Exception $e) {
            return $result->setData(['success' => false, 'message' => $e->getMessage()]);
        }
    }
}
