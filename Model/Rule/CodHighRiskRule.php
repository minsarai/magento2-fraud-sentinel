<?php
/**
 * COD High Risk Rule
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model\Rule;

use Minsar\FraudSentinel\Api\RuleInterface;
use Minsar\FraudSentinel\Model\Settings;

/**
 * COD High Risk Rule
 *
 * Adds extra weight when payment method is Cash on Delivery.
 * COD is the highest-risk payment method for fraud because there's
 * no upfront payment verification. Configurable via admin.
 */
class CodHighRiskRule implements RuleInterface
{
    /** @var array COD payment method codes */
    private const COD_METHODS = ['cashondelivery', 'cod', 'cash_on_delivery'];

    /**
     * Constructor
     *
     * @param Settings $settings Module configuration
     */
    public function __construct(
        private readonly Settings $settings
    ) {}

    /**
     * Evaluate COD risk
     *
     * @param array $context Must contain 'payment_method'
     * @return array{points: int, reason: string, rule: string}
     */
    public function evaluate(array $context): array
    {
        $paymentMethod = strtolower($context['payment_method'] ?? '');

        if (in_array($paymentMethod, self::COD_METHODS, true)) {
            $weight = $this->settings->getCodExtraWeight();
            return [
                'points' => $weight,
                'reason' => sprintf('Cash on Delivery payment (+%d points)', $weight),
                'rule' => $this->getName()
            ];
        }

        return ['points' => 0, 'reason' => '', 'rule' => $this->getName()];
    }

    /**
     * Get rule name
     *
     * @return string
     */
    public function getName(): string
    {
        return 'cod_high_risk';
    }
}
