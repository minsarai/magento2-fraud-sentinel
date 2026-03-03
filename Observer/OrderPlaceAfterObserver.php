<?php
/**
 * Order Place After Observer
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Minsar\FraudSentinel\Model\ClusterBuilder;
use Minsar\FraudSentinel\Model\Settings;
use Minsar\FraudSentinel\Model\VelocityLogFactory;
use Psr\Log\LoggerInterface;

/**
 * Order Place After Observer
 *
 * Updates identity clusters with order data and records velocity events.
 * Builds address clusters to detect shipping address reuse across accounts.
 */
class OrderPlaceAfterObserver implements ObserverInterface
{
    /**
     * Constructor
     *
     * @param ClusterBuilder $clusterBuilder Identity graph builder
     * @param VelocityLogFactory $velocityLogFactory VelocityLog model factory
     * @param Settings $settings Module configuration
     * @param LoggerInterface $logger Logger instance
     */
    public function __construct(
        private readonly ClusterBuilder $clusterBuilder,
        private readonly VelocityLogFactory $velocityLogFactory,
        private readonly Settings $settings,
        private readonly LoggerInterface $logger
    ) {}

    /**
     * Execute observer on sales_order_place_after event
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
            $order = $observer->getEvent()->getOrder();
            if (!$order) {
                return;
            }

            $customerId = (int)$order->getCustomerId();
            $email = $order->getCustomerEmail();
            $incrementId = $order->getIncrementId();
            $shippingAddress = $order->getShippingAddress();

            // Update phone cluster
            $phone = $shippingAddress ? $shippingAddress->getTelephone() : '';
            if ($phone && $email) {
                $this->clusterBuilder->addPhoneCluster($phone, $email, $customerId, $incrementId);
            }

            // Build address cluster
            if ($shippingAddress) {
                $addressString = implode('|', array_filter([
                    implode(' ', $shippingAddress->getStreet() ?: []),
                    $shippingAddress->getCity(),
                    $shippingAddress->getRegion(),
                    $shippingAddress->getPostcode(),
                    $shippingAddress->getCountryId(),
                ]));

                if ($addressString) {
                    $this->clusterBuilder->addAddressCluster($addressString, $email, $customerId, $incrementId);
                }
            }

            // Record velocity event by phone (primary identifier for MENA)
            if ($phone) {
                $velocityLog = $this->velocityLogFactory->create();
                $velocityLog->setEventType('order_placed');
                $velocityLog->setIdentifierType('phone');
                $velocityLog->setIdentifierValue($phone);
                $velocityLog->setCustomerId($customerId);
                $velocityLog->setIpAddress($order->getRemoteIp());
                $velocityLog->save();
            }

            // Also record velocity event by email — catches burst ordering from same account
            // even when phone varies or is absent
            if ($email) {
                $velocityLogEmail = $this->velocityLogFactory->create();
                $velocityLogEmail->setEventType('order_placed');
                $velocityLogEmail->setIdentifierType('email');
                $velocityLogEmail->setIdentifierValue($email);
                $velocityLogEmail->setCustomerId($customerId);
                $velocityLogEmail->setIpAddress($order->getRemoteIp());
                $velocityLogEmail->save();
            }

            // Record velocity event by IP — catches device-level burst ordering
            $ip = (string)$order->getRemoteIp();
            if ($ip) {
                $velocityLogIp = $this->velocityLogFactory->create();
                $velocityLogIp->setEventType('order_placed');
                $velocityLogIp->setIdentifierType('ip');
                $velocityLogIp->setIdentifierValue($ip);
                $velocityLogIp->setCustomerId($customerId);
                $velocityLogIp->setIpAddress($ip);
                $velocityLogIp->save();
            }

            $this->logger->info(sprintf(
                '[FRAUD_OBSERVER] Order placed: %s | Customer: #%d | Phone: %s',
                $incrementId,
                $customerId,
                $phone ?: 'N/A'
            ));
        } catch (\Exception $e) {
            $this->logger->error('[FRAUD_OBSERVER] Order place after error: ' . $e->getMessage());
        }
    }
}
