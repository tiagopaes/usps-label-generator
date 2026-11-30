<?php

namespace App\Services;

class CheapestUspsRate
{
    /**
     * @param  array<int, mixed>  $rates
     * @return array<string, mixed>|null
     */
    public function choose(array $rates): ?array
    {
        $chosen = null;
        $lowestCents = null;

        foreach ($rates as $rate) {
            if (! is_array($rate)
                || ($rate['carrier'] ?? null) !== 'USPS'
                || ($rate['currency'] ?? null) !== 'USD'
                || ! is_string($rate['id'] ?? null)
                || ($rate['id'] ?? '') === ''
                || ! is_string($rate['service'] ?? null)
                || ($rate['service'] ?? '') === ''
                || ! is_string($rate['rate'] ?? null)
                || ! preg_match('/\A\d{1,8}\.\d{2}\z/D', $rate['rate'])) {
                continue;
            }

            [$dollars, $cents] = explode('.', $rate['rate']);
            $amount = ((int) $dollars * 100) + (int) $cents;

            if ($amount === 0) {
                continue;
            }

            if ($lowestCents === null || $amount < $lowestCents) {
                $chosen = $rate;
                $lowestCents = $amount;
            }
        }

        return $chosen;
    }
}
