<?php
/**
 * RiskScore Collection
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model\ResourceModel\RiskScore;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

/**
 * RiskScore Collection
 *
 * Collection of RiskScore models.
 */
class Collection extends AbstractCollection
{
    /**
     * Initialize collection
     *
     * @return void
     */
    protected function _construct()
    {
        $this->_init(
            \Minsar\FraudSentinel\Model\RiskScore::class,
            \Minsar\FraudSentinel\Model\ResourceModel\RiskScore::class
        );
    }
}
