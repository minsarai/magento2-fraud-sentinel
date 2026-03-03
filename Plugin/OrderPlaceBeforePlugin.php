<?php
/**
 * Order Place Before Plugin
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Plugin;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderManagementInterface;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Minsar\FraudSentinel\Model\RiskScorer;
use Minsar\FraudSentinel\Model\Settings;
use Psr\Log\LoggerInterface;

/**
 * Order Place Before Plugin
 *
 * Intercepts every order placement to calculate a fraud risk score before
 * the order is persisted to the database. Depending on the score and the
 * configured thresholds the plugin can:
 *
 * - Do nothing   (score < alert_threshold)
 * - Create an alert incident (score >= alert_threshold, action = 'alert')
 * - Hold the order in 'holded' state (score >= auto_hold_threshold)
 * - Block the order entirely with a LocalizedException (score >= auto_block_threshold)
 *
 * Failures in risk scoring are caught and logged — they will never block
 * a legitimate order from being placed.
 *
 * Context built here includes items, billing/shipping details, account age,
 * and previous order count so that the AI detector rule has maximum signal.
 */
class OrderPlaceBeforePlugin
{
    /**
     * Constructor
     *
     * @param RiskScorer $riskScorer Risk scoring engine
     * @param Settings $settings Module configuration
     * @param CustomerRepositoryInterface $customerRepository Customer data access
     * @param OrderCollectionFactory $orderCollectionFactory Order collection factory
     * @param LoggerInterface $logger Logger instance
     */
    public function __construct(
        private readonly RiskScorer $riskScorer,
        private readonly Settings $settings,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly OrderCollectionFactory $orderCollectionFactory,
        private readonly LoggerInterface $logger
    ) {}

    /**
     * Before place order — score the order for fraud risk
     *
     * Builds a rich context array from the order and customer data, passes
     * it through the risk scoring engine, and takes action if thresholds
     * are exceeded. The order argument is returned unchanged unless held.
     *
     * @param OrderManagementInterface $subject Order management service
     * @param OrderInterface $order Order being placed
     * @return array Modified arguments passed to the original place() method
     * @throws LocalizedException If the order is blocked due to a critical risk score
     */
    public function beforePlace(
        OrderManagementInterface $subject,
        OrderInterface $order
    ): array {
        if (!$this->settings->isEnabled()) {
            return [$order];
        }

        try {
            $context   = $this->buildContext($order);
            $riskScore = $this->riskScorer->score($context);
            $action    = $riskScore->getActionTaken();

            if ($action === 'hold') {
                // Set order to holded state before it is saved to DB
                $order->setState(\Magento\Sales\Model\Order::STATE_HOLDED);
                $order->setStatus(\Magento\Sales\Model\Order::STATE_HOLDED);
                $this->logger->warning(sprintf(
                    '[FRAUD_PLUGIN] Order %s held by Fraud Sentinel | Score: %d',
                    $order->getIncrementId(),
                    $riskScore->getScore()
                ));
            }

            if ($action === 'block') {
                $this->logger->critical(sprintf(
                    '[FRAUD_PLUGIN] Order %s BLOCKED by Fraud Sentinel | Score: %d',
                    $order->getIncrementId(),
                    $riskScore->getScore()
                ));
                throw new LocalizedException(
                    __('Unable to place order. Please contact customer support.')
                );
            }

        } catch (LocalizedException $e) {
            // Re-throw block exceptions — they are intentional
            throw $e;
        } catch (\Exception $e) {
            // Never let scoring errors block order placement — log and continue
            $this->logger->error(sprintf(
                '[FRAUD_PLUGIN] Scoring failed for order %s, allowing order: %s',
                $order->getIncrementId() ?? 'unknown',
                $e->getMessage()
            ));
        }

        return [$order];
    }

    /**
     * Build a comprehensive scoring context from order data
     *
     * Gathers all available signals into a single array:
     * - Customer identity (email, phone, account age, previous orders)
     * - Address data (billing, shipping, match flag, hashed for clustering)
     * - Order items (name, SKU, qty, price for AI analysis)
     * - Payment method, order total, IP address
     *
     * Each lookup that could fail (customer repo, order collection) has its
     * own try-catch so a single failure does not lose all other signals.
     *
     * @param OrderInterface $order The order being placed
     * @return array Flat context array for risk scoring rules
     */
    private function buildContext(OrderInterface $order): array
    {
        $shippingAddress = $order->getShippingAddress();
        $billingAddress  = $order->getBillingAddress();

        $phone           = $shippingAddress ? (string)$shippingAddress->getTelephone() : '';
        $shippingCountry = $shippingAddress ? (string)$shippingAddress->getCountryId() : '';
        $billingCountry  = $billingAddress  ? (string)$billingAddress->getCountryId()  : '';

        // Build normalized address string for SHA-256 clustering key
        $addressParts = [];
        if ($shippingAddress) {
            $addressParts = array_filter([
                implode(' ', $shippingAddress->getStreet() ?: []),
                $shippingAddress->getCity(),
                $shippingAddress->getRegion(),
                $shippingAddress->getPostcode(),
                $shippingAddress->getCountryId(),
            ]);
        }
        $addressHash = $addressParts
            ? hash('sha256', strtolower(implode('|', $addressParts)))
            : '';

        // Whether the billing and shipping countries match
        $billingMatchesShipping = $billingCountry !== '' && $shippingCountry !== ''
            && $billingCountry === $shippingCountry;

        // Collect all top-level items (skip bundle/configurable children)
        $items = [];
        foreach ($order->getItems() ?? [] as $item) {
            if ($item->getParentItemId()) {
                continue;
            }
            $items[] = [
                'name'  => (string)($item->getName() ?? ''),
                'sku'   => (string)($item->getSku() ?? ''),
                'qty'   => (float)$item->getQtyOrdered(),
                'price' => (float)$item->getPrice(),
            ];
        }

        // Customer-level data — fetched from repository for accuracy
        $customerCreatedAt    = null;
        $accountCountry       = '';
        $accountAgeDays       = null;
        $previousOrderCount   = 0;

        $customerId = (int)$order->getCustomerId();
        if ($customerId) {
            try {
                $customer          = $this->customerRepository->getById($customerId);
                $customerCreatedAt = $customer->getCreatedAt();
                $accountCountry    = '';

                // Use billing address country as the registered account country
                $defaultBillingId = $customer->getDefaultBilling();
                if ($defaultBillingId) {
                    foreach ($customer->getAddresses() as $address) {
                        if ($address->getId() == $defaultBillingId) {
                            $accountCountry = (string)$address->getCountryId();
                            break;
                        }
                    }
                }

                // Compute account age in whole days from creation date
                if ($customerCreatedAt) {
                    try {
                        $created    = new \DateTime($customerCreatedAt);
                        $accountAgeDays = (int)(new \DateTime())->diff($created)->days;
                    } catch (\Exception) {
                        $accountAgeDays = null;
                    }
                }

            } catch (\Exception $e) {
                $this->logger->warning(sprintf(
                    '[FRAUD_PLUGIN] Could not load customer #%d for context: %s',
                    $customerId,
                    $e->getMessage()
                ));
            }

            // Count previous completed orders for this customer
            try {
                $orderCollection = $this->orderCollectionFactory->create();
                $orderCollection->addFieldToFilter('customer_id', $customerId);
                $previousOrderCount = (int)$orderCollection->getSize();
            } catch (\Exception $e) {
                $this->logger->warning(sprintf(
                    '[FRAUD_PLUGIN] Could not count previous orders for customer #%d: %s',
                    $customerId,
                    $e->getMessage()
                ));
            }
        }

        return [
            // Order identification
            'entity_type'           => 'order',
            'entity_id'             => (int)$order->getEntityId(),
            'order_increment_id'    => (string)($order->getIncrementId() ?? ''),
            // Customer identity
            'customer_id'           => $customerId,
            'customer_email'        => (string)($order->getCustomerEmail() ?? ''),
            'customer_created_at'   => $customerCreatedAt,
            'account_age_days'      => $accountAgeDays,
            'previous_order_count'  => $previousOrderCount,
            'is_guest'              => $customerId === 0,
            // Phone and geo
            'phone'                 => $phone,
            'account_country'       => $accountCountry,
            'billing_country'       => $billingCountry,
            'shipping_country'      => $shippingCountry,
            'billing_matches_shipping' => $billingMatchesShipping,
            // Address for clustering
            'address_hash'          => $addressHash,
            // Payment and order value
            'payment_method'        => $order->getPayment() ? (string)$order->getPayment()->getMethod() : '',
            'grand_total'           => (float)$order->getGrandTotal(),
            'order_currency_code'   => (string)($order->getOrderCurrencyCode() ?? 'USD'),
            // Items ordered (used by AI detector rule)
            'items'                 => $items,
            'items_count'           => count($items),
            // Network
            'ip_address'            => (string)($order->getRemoteIp() ?? ''),
        ];
    }
}
