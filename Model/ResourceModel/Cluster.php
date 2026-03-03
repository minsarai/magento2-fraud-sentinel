<?php
/**
 * Cluster Resource Model
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * Cluster Resource Model
 *
 * Handles database operations for Cluster entity.
 */
class Cluster extends AbstractDb
{
    /**
     * Initialize resource model
     *
     * @return void
     */
    protected function _construct()
    {
        $this->_init('minsar_fraud_cluster', 'cluster_id');
    }
}
