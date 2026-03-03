<?php
/**
 * Incident View Controller
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Controller\Adminhtml\Incident;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\View\Result\PageFactory;

/**
 * Single incident detail view controller
 */
class View extends Action
{
    public const ADMIN_RESOURCE = 'Minsar_FraudSentinel::incidents';

    /**
     * Constructor
     *
     * @param Context $context Backend context
     * @param PageFactory $pageFactory Page result factory
     */
    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory
    ) {
        parent::__construct($context);
    }

    /**
     * Execute controller action
     *
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $page = $this->pageFactory->create();
        $page->setActiveMenu('Minsar_FraudSentinel::incidents');
        $page->getConfig()->getTitle()->prepend(__('Fraud Sentinel - Incident Detail'));
        return $page;
    }
}
