<?php
/**
 * Account Age Risk Rule
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model\Rule;

use Minsar\FraudSentinel\Api\RuleInterface;

/**
 * Account Age Rule
 *
 * Flags orders from very new accounts. New accounts placing orders
 * immediately (especially COD) is a strong fraud signal.
 * - Account < 1 hour: +30 points
 * - Account < 24 hours: +15 points
 * - Account < 7 days: +5 points
 */
class AccountAgeRule implements RuleInterface
{
    /**
     * Evaluate account age risk
     *
     * @param array $context Must contain 'customer_created_at' (datetime string)
     * @return array{points: int, reason: string, rule: string}
     */
    public function evaluate(array $context): array
    {
        $createdAt = $context['customer_created_at'] ?? null;
        if (!$createdAt) {
            return ['points' => 0, 'reason' => '', 'rule' => $this->getName()];
        }

        try {
            $created = new \DateTime($createdAt);
            $now = new \DateTime();
            $diffHours = ($now->getTimestamp() - $created->getTimestamp()) / 3600;
        } catch (\Exception $e) {
            return ['points' => 0, 'reason' => '', 'rule' => $this->getName()];
        }

        if ($diffHours < 1) {
            return [
                'points' => 30,
                'reason' => sprintf('Account created %d minutes ago (very new)', (int)($diffHours * 60)),
                'rule' => $this->getName()
            ];
        }

        if ($diffHours < 24) {
            return [
                'points' => 15,
                'reason' => sprintf('Account created %d hours ago (new)', (int)$diffHours),
                'rule' => $this->getName()
            ];
        }

        if ($diffHours < 168) {
            return [
                'points' => 5,
                'reason' => sprintf('Account created %d days ago', (int)($diffHours / 24)),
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
        return 'account_age';
    }
}
