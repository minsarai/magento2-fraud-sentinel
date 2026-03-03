<?php
/**
 * Incident Collection
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model\ResourceModel\Incident;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

/**
 * Incident Collection
 *
 * Collection of Incident models.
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
            \Minsar\FraudSentinel\Model\Incident::class,
            \Minsar\FraudSentinel\Model\ResourceModel\Incident::class
        );
    }
}
