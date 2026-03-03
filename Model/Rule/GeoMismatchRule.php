<?php
/**
 * Geo Mismatch Risk Rule
 *
 * @link https://minsar.vercel.app/
 * @author Minsar Team <saifali.openai@gmail.com>
 */
declare(strict_types=1);

namespace Minsar\FraudSentinel\Model\Rule;

use Minsar\FraudSentinel\Api\RuleInterface;

/**
 * Geo Mismatch Rule
 *
 * Detects when account country doesn't match shipping country.
 * This would have caught the UAE accounts shipping to KSA incident.
 * - Account country != shipping country: +20 points
 * - Phone country code != shipping country: +15 points
 */
class GeoMismatchRule implements RuleInterface
{
    /**
     * Evaluate geo mismatch risk
     *
     * @param array $context Must contain 'account_country', 'shipping_country'
     * @return array{points: int, reason: string, rule: string}
     */
    public function evaluate(array $context): array
    {
        $accountCountry = strtoupper($context['account_country'] ?? '');
        $shippingCountry = strtoupper($context['shipping_country'] ?? '');
        $phone = $context['phone'] ?? '';

        $points = 0;
        $reasons = [];

        if ($accountCountry && $shippingCountry && $accountCountry !== $shippingCountry) {
            $points += 20;
            $reasons[] = sprintf(
                'Account country (%s) differs from shipping country (%s)',
                $accountCountry,
                $shippingCountry
            );
        }

        if ($phone && $shippingCountry) {
            $phoneCountry = $this->detectPhoneCountry($phone);
            if ($phoneCountry && $phoneCountry !== $shippingCountry) {
                $points += 15;
                $reasons[] = sprintf(
                    'Phone country code (%s) differs from shipping country (%s)',
                    $phoneCountry,
                    $shippingCountry
                );
            }
        }

        return [
            'points' => min($points, 35),
            'reason' => implode('; ', $reasons),
            'rule' => $this->getName()
        ];
    }

    /**
     * Detect country from phone number prefix
     *
     * @param string $phone Phone number with country code
     * @return string|null ISO country code or null
     */
    private function detectPhoneCountry(string $phone): ?string
    {
        $phone = preg_replace('/[^+\d]/', '', $phone);

        // Sorted longest-first to ensure most-specific prefix matches first
        $prefixes = [
            // GCC / MENA (primary markets)
            '+971' => 'AE', // UAE
            '+966' => 'SA', // Saudi Arabia
            '+965' => 'KW', // Kuwait
            '+974' => 'QA', // Qatar
            '+973' => 'BH', // Bahrain
            '+968' => 'OM', // Oman
            '+962' => 'JO', // Jordan
            '+961' => 'LB', // Lebanon
            '+963' => 'SY', // Syria
            '+964' => 'IQ', // Iraq
            '+967' => 'YE', // Yemen
            '+20'  => 'EG', // Egypt
            '+212' => 'MA', // Morocco
            '+213' => 'DZ', // Algeria
            '+216' => 'TN', // Tunisia
            '+218' => 'LY', // Libya
            '+249' => 'SD', // Sudan
            // Asia
            '+91'  => 'IN', // India
            '+92'  => 'PK', // Pakistan
            '+880' => 'BD', // Bangladesh
            '+94'  => 'LK', // Sri Lanka
            '+977' => 'NP', // Nepal
            '+63'  => 'PH', // Philippines
            '+62'  => 'ID', // Indonesia
            '+60'  => 'MY', // Malaysia
            '+66'  => 'TH', // Thailand
            '+84'  => 'VN', // Vietnam
            // Europe / North America
            '+44'  => 'GB', // UK
            '+49'  => 'DE', // Germany
            '+33'  => 'FR', // France
            '+39'  => 'IT', // Italy
            '+34'  => 'ES', // Spain
            '+31'  => 'NL', // Netherlands
            '+1'   => 'US', // USA / Canada
            // Other
            '+7'   => 'RU', // Russia
            '+55'  => 'BR', // Brazil
            '+86'  => 'CN', // China
            '+81'  => 'JP', // Japan
            '+82'  => 'KR', // South Korea
            '+27'  => 'ZA', // South Africa
            '+234' => 'NG', // Nigeria
            '+254' => 'KE', // Kenya
            '+256' => 'UG', // Uganda
            '+255' => 'TZ', // Tanzania
        ];

        foreach ($prefixes as $prefix => $country) {
            if (str_starts_with($phone, $prefix)) {
                return $country;
            }
        }

        return null;
    }

    /**
     * Get rule name
     *
     * @return string
     */
    public function getName(): string
    {
        return 'geo_mismatch';
    }
}
