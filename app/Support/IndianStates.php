<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Official Indian GST State & Union Territory Codes (01-38).
 */
final class IndianStates
{
    /**
     * @var array<string, string> Code => State Name
     */
    public const STATES = [
        '01' => 'Jammu and Kashmir',
        '02' => 'Himachal Pradesh',
        '03' => 'Punjab',
        '04' => 'Chandigarh',
        '05' => 'Uttarakhand',
        '06' => 'Haryana',
        '07' => 'Delhi',
        '08' => 'Rajasthan',
        '09' => 'Uttar Pradesh',
        '10' => 'Bihar',
        '11' => 'Sikkim',
        '12' => 'Arunachal Pradesh',
        '13' => 'Nagaland',
        '14' => 'Manipur',
        '15' => 'Mizoram',
        '16' => 'Tripura',
        '17' => 'Meghalaya',
        '18' => 'Assam',
        '19' => 'West Bengal',
        '20' => 'Jharkhand',
        '21' => 'Odisha',
        '22' => 'Chhattisgarh',
        '23' => 'Madhya Pradesh',
        '24' => 'Gujarat',
        '26' => 'Dadra and Nagar Haveli and Daman and Diu',
        '27' => 'Maharashtra',
        '28' => 'Andhra Pradesh',
        '29' => 'Karnataka',
        '30' => 'Goa',
        '31' => 'Lakshadweep',
        '32' => 'Kerala',
        '33' => 'Tamil Nadu',
        '34' => 'Puducherry',
        '35' => 'Andaman and Nicobar Islands',
        '36' => 'Telangana',
        '37' => 'Andhra Pradesh',
        '38' => 'Ladakh',
    ];

    /**
     * @return array<string, string> State Name => "Name (Code)"
     */
    public static function selectOptions(): array
    {
        $options = [];
        foreach (self::STATES as $code => $name) {
            $codeStr = str_pad((string) $code, 2, '0', STR_PAD_LEFT);
            if ($codeStr === '28') {
                continue; // 37 is active Andhra Pradesh GST code
            }
            $options[$name] = "{$name} ({$codeStr})";
        }
        asort($options);

        return $options;
    }

    public static function codeFromState(?string $stateName): ?string
    {
        if (! $stateName) {
            return null;
        }

        $needle = strtolower(trim($stateName));
        if ($needle === '' || $needle === 'india') {
            return null;
        }

        // Direct 2-digit code
        if (isset(self::STATES[$needle])) {
            return $needle;
        }

        $aliases = [
            'wb' => '19',
            'mh' => '27',
            'dl' => '07',
            'new delhi' => '07',
            'ncr' => '07',
            'ka' => '29',
            'tn' => '33',
            'kl' => '32',
            'gj' => '24',
            'rj' => '08',
            'up' => '09',
            'hr' => '06',
            'pb' => '03',
            'mp' => '23',
            'ts' => '36',
            'ap' => '37',
            'orissa' => '21',
            'pondicherry' => '34',
        ];

        if (isset($aliases[$needle])) {
            return $aliases[$needle];
        }

        foreach (self::STATES as $code => $name) {
            if (strtolower($name) === $needle || str_contains($needle, strtolower($name))) {
                $codeStr = str_pad((string) $code, 2, '0', STR_PAD_LEFT);

                return $codeStr === '28' ? '37' : $codeStr;
            }
        }

        return null;
    }

    public static function codeFromGstin(?string $gstin): ?string
    {
        if (! $gstin) {
            return null;
        }
        $clean = strtoupper(trim($gstin));
        if (preg_match('/^([0-9]{2})/', $clean, $m) && isset(self::STATES[$m[1]])) {
            return $m[1];
        }

        return null;
    }

    public static function nameFromCode(?string $code): ?string
    {
        if (! $code) {
            return null;
        }

        return self::STATES[str_pad($code, 2, '0', STR_PAD_LEFT)] ?? null;
    }

    public static function isValidGstin(?string $gstin): bool
    {
        if (! $gstin) {
            return false;
        }

        return (bool) preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', strtoupper(trim($gstin)));
    }
}
