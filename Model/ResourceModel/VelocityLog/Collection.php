<?php
/**
 * VelocityLog Collection
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model\ResourceModel\VelocityLog;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

/**
 * VelocityLog Collection
 *
 * Collection of VelocityLog models.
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
            \Minsar\FraudSentinel\Model\VelocityLog::class,
            \Minsar\FraudSentinel\Model\ResourceModel\VelocityLog::class
        );
    }
}
