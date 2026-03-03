<?php
/**
 * Cluster Collection
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model\ResourceModel\Cluster;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

/**
 * Cluster Collection
 *
 * Collection of Cluster models.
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
            \Minsar\FraudSentinel\Model\Cluster::class,
            \Minsar\FraudSentinel\Model\ResourceModel\Cluster::class
        );
    }
}
