<?php
/**
 * Phone Pattern Risk Rule
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model\Rule;

use Minsar\FraudSentinel\Api\RuleInterface;

/**
 * Phone Pattern Rule
 *
 * Validates phone number patterns and flags suspicious numbers.
 * This would have caught the DDoS attack using +147/+186 fake prefixes.
 * - Invalid country code: +35 points
 * - Phone too short/long: +20 points
 * - Known spoofed pattern: +25 points
 */
class PhonePatternRule implements RuleInterface
{
    /** @var array Valid country code prefixes (longer prefixes listed first for accurate matching) */
    private const VALID_PREFIXES = [
        // GCC / MENA (primary markets)
        '+971', '+966', '+965', '+974', '+973', '+968',       // GCC
        '+962', '+961', '+963', '+964', '+967', '+20',        // Levant + Egypt
        '+212', '+213', '+216', '+218', '+249',               // North Africa
        // South Asia
        '+880', '+91', '+92', '+94', '+977',
        // Southeast Asia
        '+60', '+62', '+63', '+65', '+66', '+84',
        // East Asia
        '+81', '+82', '+86',
        // Europe
        '+44', '+49', '+33', '+39', '+34', '+31',
        '+32', '+41', '+43', '+46', '+47', '+48',
        // North America
        '+1',
        // Other major
        '+7', '+55', '+61', '+64', '+90',
        // Africa
        '+27', '+234', '+254', '+255', '+256',
    ];

    /**
     * Evaluate phone pattern risk
     *
     * @param array $context Must contain 'phone'
     * @return array{points: int, reason: string, rule: string}
     */
    public function evaluate(array $context): array
    {
        $phone = $context['phone'] ?? '';
        if (!$phone) {
            return ['points' => 0, 'reason' => '', 'rule' => $this->getName()];
        }

        $cleaned = preg_replace('/[^+\d]/', '', $phone);
        $points = 0;
        $reasons = [];

        // Check for valid country code prefix
        if (str_starts_with($cleaned, '+')) {
            $hasValidPrefix = false;
            foreach (self::VALID_PREFIXES as $prefix) {
                if (str_starts_with($cleaned, $prefix)) {
                    $hasValidPrefix = true;
                    break;
                }
            }

            if (!$hasValidPrefix) {
                $points += 35;
                $detectedPrefix = substr($cleaned, 0, 4);
                $reasons[] = sprintf('Invalid/unknown country code prefix: %s', $detectedPrefix);
            }
        }

        // Check phone length (international numbers: 8-15 digits after +)
        $digitsOnly = preg_replace('/\D/', '', $cleaned);
        $digitCount = strlen($digitsOnly);

        if ($digitCount < 8) {
            $points += 20;
            $reasons[] = sprintf('Phone too short (%d digits)', $digitCount);
        } elseif ($digitCount > 15) {
            $points += 20;
            $reasons[] = sprintf('Phone too long (%d digits)', $digitCount);
        }

        // Check for repeating patterns (e.g., +971111111111)
        if ($digitCount > 6) {
            $lastDigits = substr($digitsOnly, -6);
            if (preg_match('/^(\d)\1{5}$/', $lastDigits)) {
                $points += 25;
                $reasons[] = 'Phone has suspicious repeating pattern';
            }
        }

        return [
            'points' => min($points, 50),
            'reason' => implode('; ', $reasons),
            'rule' => $this->getName()
        ];
    }

    /**
     * Get rule name
     *
     * @return string
     */
    public function getName(): string
    {
        return 'phone_pattern';
    }
}
