<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\IndianStates;
use Carbon\CarbonInterface;

class GstCalculatorService
{
    /**
     * Indian Financial Year (April 1 – March 31), e.g. "26-27".
     */
    public function financialYear(?CarbonInterface $date = null): string
    {
        $d = $date ?? now();
        $year = (int) $d->format('Y');
        $month = (int) $d->format('n');

        $startYear = $month >= 4 ? $year : $year - 1;
        $endYear = $startYear + 1;

        return substr((string) $startYear, -2) . '-' . substr((string) $endYear, -2);
    }

    /**
     * Determine Seller/Buyer GST state codes, Place of Supply, and Intra-state vs Inter-state tax split.
     *
     * @return array{seller_state: string, seller_state_code: string, buyer_state: string, buyer_state_code: string, place_of_supply: string, is_interstate: bool}
     */
    public function resolvePlaceOfSupply(
        ?string $sellerState,
        ?string $sellerGstin,
        ?string $buyerState,
        ?string $buyerGstin,
    ): array {
        $sellerCode = IndianStates::codeFromGstin($sellerGstin)
            ?? IndianStates::codeFromState($sellerState)
            ?? '19';
        $sellerName = IndianStates::nameFromCode($sellerCode) ?? ($sellerState ?: 'West Bengal');

        $buyerCode = IndianStates::codeFromGstin($buyerGstin)
            ?? IndianStates::codeFromState($buyerState)
            ?? $sellerCode;
        $buyerName = IndianStates::nameFromCode($buyerCode) ?? ($buyerState ?: $sellerName);

        $isInterstate = $sellerCode !== $buyerCode;

        return [
            'seller_state' => $sellerName,
            'seller_state_code' => $sellerCode,
            'buyer_state' => $buyerName,
            'buyer_state_code' => $buyerCode,
            'place_of_supply' => "{$buyerName} ({$buyerCode})",
            'is_interstate' => $isInterstate,
        ];
    }

    /**
     * Compute line-item Taxable Value, CGST/SGST or IGST amounts, and Line Total.
     *
     * @return array{taxable_value: float, gst_rate: float, cgst_rate: float, cgst_amount: float, sgst_rate: float, sgst_amount: float, igst_rate: float, igst_amount: float, total_tax: float, line_total: float}
     */
    public function calculateLine(
        float $unitPrice,
        int $quantity,
        float $discountAmount,
        float $gstRate,
        bool $isInterstate,
        string $taxMode = 'exclusive',
    ): array {
        $qty = max(1, $quantity);
        $gross = round(max(0.0, $unitPrice) * $qty, 2);
        $discount = min($gross, round(max(0.0, $discountAmount), 2));
        $netBase = round($gross - $discount, 2);
        $rate = max(0.0, round($gstRate, 2));

        if ($taxMode === 'inclusive' && $rate > 0) {
            $taxable = round($netBase / (1 + ($rate / 100)), 2);
            $totalTax = round($netBase - $taxable, 2);
            $lineTotal = $netBase;
        } else {
            $taxable = $netBase;
            $totalTax = round($taxable * ($rate / 100), 2);
            $lineTotal = round($taxable + $totalTax, 2);
        }

        if ($isInterstate) {
            $cgstRate = 0.0;
            $cgstAmount = 0.0;
            $sgstRate = 0.0;
            $sgstAmount = 0.0;
            $igstRate = $rate;
            $igstAmount = $totalTax;
        } else {
            $halfRate = round($rate / 2, 2);
            $cgstRate = $halfRate;
            $sgstRate = round($rate - $halfRate, 2);
            $cgstAmount = round($totalTax / 2, 2);
            $sgstAmount = round($totalTax - $cgstAmount, 2);
            $igstRate = 0.0;
            $igstAmount = 0.0;
        }

        return [
            'taxable_value' => $taxable,
            'gst_rate' => $rate,
            'cgst_rate' => $cgstRate,
            'cgst_amount' => $cgstAmount,
            'sgst_rate' => $sgstRate,
            'sgst_amount' => $sgstAmount,
            'igst_rate' => $igstRate,
            'igst_amount' => $igstAmount,
            'total_tax' => $totalTax,
            'line_total' => $lineTotal,
        ];
    }

    /**
     * Convert an INR amount into Indian legal invoice wording (Crore / Lakh / Thousand / Paise).
     */
    public function amountInWordsInr(float $amount): string
    {
        $amount = round(max(0.0, $amount), 2);
        $rupees = (int) floor($amount);
        $paise = (int) round(($amount - $rupees) * 100);

        $rupeeWords = $rupees === 0 ? 'Zero' : $this->numberToIndianWords($rupees);

        if ($paise > 0) {
            $paiseWords = $this->numberToIndianWords($paise);

            return "Rupees {$rupeeWords} and {$paiseWords} Paise Only";
        }

        return "Rupees {$rupeeWords} Only";
    }

    private function numberToIndianWords(int $num): string
    {
        $ones = [
            0 => '', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four', 5 => 'Five',
            6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine', 10 => 'Ten',
            11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen', 14 => 'Fourteen',
            15 => 'Fifteen', 16 => 'Sixteen', 17 => 'Seventeen', 18 => 'Eighteen', 19 => 'Nineteen',
        ];
        $tens = [
            2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty',
            6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety',
        ];

        $twoDigit = static function (int $n) use ($ones, $tens): string {
            if ($n < 20) {
                return $ones[$n];
            }
            $t = intdiv($n, 10);
            $r = $n % 10;

            return trim($tens[$t] . ' ' . $ones[$r]);
        };

        $parts = [];

        if ($num >= 10000000) {
            $crores = intdiv($num, 10000000);
            $parts[] = $this->numberToIndianWords($crores) . ' Crore';
            $num %= 10000000;
        }
        if ($num >= 100000) {
            $lakhs = intdiv($num, 100000);
            $parts[] = $twoDigit($lakhs) . ' Lakh';
            $num %= 100000;
        }
        if ($num >= 1000) {
            $thousands = intdiv($num, 1000);
            $parts[] = $twoDigit($thousands) . ' Thousand';
            $num %= 1000;
        }
        if ($num >= 100) {
            $hundreds = intdiv($num, 100);
            $parts[] = $ones[$hundreds] . ' Hundred';
            $num %= 100;
        }
        if ($num > 0) {
            $parts[] = $twoDigit($num);
        }

        return trim(implode(' ', $parts));
    }
}
