<?php
/**
 * Cluster Model
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model;

use Magento\Framework\Model\AbstractModel;

/**
 * Cluster model representing an identity cluster
 *
 * Links phone numbers, addresses, and emails to detect multi-account fraud.
 *
 * @method int getClusterId()
 * @method $this setClusterId(int $value)
 * @method string getClusterKey()
 * @method $this setClusterKey(string $value)
 * @method string getClusterType()
 * @method $this setClusterType(string $value)
 * @method string getPhone()
 * @method $this setPhone(string $value)
 * @method string getAddressHash()
 * @method $this setAddressHash(string $value)
 * @method string getLinkedEmails()
 * @method $this setLinkedEmails(string $value)
 * @method string getLinkedCustomerIds()
 * @method $this setLinkedCustomerIds(string $value)
 * @method string getLinkedOrderIds()
 * @method $this setLinkedOrderIds(string $value)
 * @method int getOrderCount()
 * @method $this setOrderCount(int $value)
 * @method string getRiskLevel()
 * @method $this setRiskLevel(string $value)
 * @method string getFirstSeenAt()
 * @method $this setFirstSeenAt(string $value)
 * @method string getLastSeenAt()
 * @method $this setLastSeenAt(string $value)
 * @method string getCreatedAt()
 * @method $this setCreatedAt(string $value)
 */
class Cluster extends AbstractModel
{
    /**
     * Initialize resource model
     *
     * @return void
     */
    protected function _construct()
    {
        $this->_init(\Minsar\FraudSentinel\Model\ResourceModel\Cluster::class);
    }
}
