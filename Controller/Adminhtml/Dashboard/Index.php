<?php
/**
 * Dashboard Controller
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Controller\Adminhtml\Dashboard;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\View\Result\PageFactory;

/**
 * Fraud Sentinel Dashboard controller
 */
class Index extends Action
{
    public const ADMIN_RESOURCE = 'Minsar_FraudSentinel::dashboard';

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
        $page->setActiveMenu('Minsar_FraudSentinel::dashboard');
        $page->getConfig()->getTitle()->prepend(__('Fraud Sentinel - Dashboard'));
        return $page;
    }
}
