<?php
/**
 * Customer Register Observer
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Observer;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Minsar\FraudSentinel\Model\ClusterBuilder;
use Minsar\FraudSentinel\Model\Settings;
use Minsar\FraudSentinel\Model\VelocityLogFactory;
use Psr\Log\LoggerInterface;

/**
 * Customer Register Observer
 *
 * Feeds the identity graph when new customers register.
 * Records velocity events to detect account creation bursts (DDoS).
 */
class CustomerRegisterObserver implements ObserverInterface
{
    /**
     * Constructor
     *
     * @param ClusterBuilder $clusterBuilder Identity graph builder
     * @param VelocityLogFactory $velocityLogFactory VelocityLog model factory
     * @param Settings $settings Module configuration
     * @param CustomerRepositoryInterface $customerRepository Customer repository
     * @param LoggerInterface $logger Logger instance
     */
    public function __construct(
        private readonly ClusterBuilder $clusterBuilder,
        private readonly VelocityLogFactory $velocityLogFactory,
        private readonly Settings $settings,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly LoggerInterface $logger
    ) {}

    /**
     * Execute observer on customer_register_success event
     *
     * @param Observer $observer Event observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        if (!$this->settings->isEnabled()) {
            return;
        }

        try {
            $customer = $observer->getEvent()->getCustomer();
            if (!$customer) {
                return;
            }

            $customerId = (int)$customer->getId();
            $email = $customer->getEmail();

            // Get phone from customer's default billing address.
            // Phone is on address entities, not the Customer entity itself.
            // If no address exists at registration, clustering happens at first order.
            $phone = '';
            try {
                $fullCustomer = $this->customerRepository->getById($customerId);
                $defaultBillingId = $fullCustomer->getDefaultBilling();
                foreach ($fullCustomer->getAddresses() as $address) {
                    $tel = (string)$address->getTelephone();
                    if ($tel && ($defaultBillingId === null || $address->getId() == $defaultBillingId)) {
                        $phone = $tel;
                        break;
                    }
                }
            } catch (\Exception $e) {
                $this->logger->debug(
                    '[FRAUD_OBSERVER] Could not load customer address for phone clustering: ' . $e->getMessage()
                );
            }

            // Build phone cluster if phone available
            if ($phone) {
                $this->clusterBuilder->addPhoneCluster($phone, $email, $customerId);
            }

            // Record velocity event for account creation by email
            $velocityLog = $this->velocityLogFactory->create();
            $velocityLog->setEventType('account_created');
            $velocityLog->setIdentifierType('email');
            $velocityLog->setIdentifierValue($email);
            $velocityLog->setCustomerId($customerId);
            $velocityLog->save();

            // Also record by phone if available (catches burst registration with same number)
            if ($phone) {
                $velocityLogPhone = $this->velocityLogFactory->create();
                $velocityLogPhone->setEventType('account_created');
                $velocityLogPhone->setIdentifierType('phone');
                $velocityLogPhone->setIdentifierValue($phone);
                $velocityLogPhone->setCustomerId($customerId);
                $velocityLogPhone->save();
            }

            $this->logger->info(sprintf(
                '[FRAUD_OBSERVER] Customer registered: #%d (%s)',
                $customerId,
                $email
            ));
        } catch (\Exception $e) {
            $this->logger->error('[FRAUD_OBSERVER] Customer register error: ' . $e->getMessage());
        }
    }
}
