<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Pages;

use App\Enums\DistributorPaymentMode;
use App\Filament\Distributor\Resources\Sales\SaleResource;
use App\Models\ProductUnit;
use App\Models\User;
use App\Services\ProductUnitService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class ScanSell extends Page
{
    protected static ?string $navigationLabel = 'Scan & Sell (QR)';

    protected static ?string $title = 'Scan & Sell Pieces (QR / Code)';

    protected static ?string $slug = 'scan-sell';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected string $view = 'filament.distributor.pages.scan-sell';

    public string $manualCode = '';

    public ?string $scanError = null;

    public ?string $scanSuccess = null;

    /**
     * @var array<int, array{unit_id: int, unit_code: string, product_name: string, variant_label: string, sku: string, batch_code: ?string, mrp_price: float, unit_price: float}>
     */
    public array $cart = [];

    public string $paymentMode = 'cash';

    public string $paymentReference = '';

    public float|string $discountAmount = 0;

    public string $buyerName = '';

    public string $buyerPhone = '';

    public string $notes = '';

    public function mount(): void
    {
        $prefill = (string) request()->query('code', '');
        if ($prefill !== '') {
            $this->addScannedCode($prefill);
        }
    }

    public function addManualCode(): void
    {
        $code = trim($this->manualCode);
        if ($code === '') {
            return;
        }

        $this->addScannedCode($code);
        $this->manualCode = '';
    }

    public function addScannedCode(string $rawCode): void
    {
        $this->scanError = null;
        $this->scanSuccess = null;

        /** @var User|null $user */
        $user = Auth::user();
        $distributor = $user?->distributor;

        if (! $distributor) {
            $this->scanError = 'Your account is not linked to an active distributor/store.';

            return;
        }

        $normalized = ProductUnit::normalizeCode($rawCode);
        foreach ($this->cart as $existing) {
            if ($existing['unit_code'] === $normalized) {
                $this->scanError = "Piece {$normalized} is already in your sale list.";

                return;
            }
        }

        try {
            $unit = app(ProductUnitService::class)->validateUnitForSale($rawCode, $distributor);
        } catch (InvalidArgumentException $e) {
            $this->scanError = $e->getMessage();

            return;
        }

        $mrp = round((float) ($unit->variant?->price ?? 0), 2);

        $this->cart[] = [
            'unit_id' => $unit->id,
            'unit_code' => $unit->unit_code,
            'product_name' => $unit->variant?->product?->name ?? 'Henley Product',
            'variant_label' => $unit->variant?->option_label ?? 'Standard',
            'sku' => $unit->variant?->sku ?? '—',
            'batch_code' => $unit->batch?->batch_code,
            'mrp_price' => $mrp,
            'unit_price' => $mrp,
        ];

        $this->scanSuccess = "Added {$unit->unit_code} — {$unit->variant?->product?->name} ({$unit->variant?->option_label})";
    }

    public function removeCartItem(int $index): void
    {
        unset($this->cart[$index]);
        $this->cart = array_values($this->cart);
    }

    public function clearCart(): void
    {
        $this->cart = [];
        $this->scanError = null;
        $this->scanSuccess = null;
    }

    public function getSubtotal(): float
    {
        $sum = 0.0;
        foreach ($this->cart as $item) {
            $sum += max(0.0, (float) ($item['unit_price'] ?? 0));
        }

        return round($sum, 2);
    }

    public function getNetTotal(): float
    {
        $subtotal = $this->getSubtotal();
        $discount = min($subtotal, max(0.0, (float) ($this->discountAmount ?: 0)));

        return round(max(0.0, $subtotal - $discount), 2);
    }

    /**
     * @return array<string, string>
     */
    public function getPaymentModeOptions(): array
    {
        return collect(DistributorPaymentMode::cases())
            ->mapWithKeys(fn (DistributorPaymentMode $m): array => [$m->value => $m->label()])
            ->all();
    }

    public function completeSale(): void
    {
        $this->scanError = null;

        if (empty($this->cart)) {
            $this->scanError = 'Scan or enter at least one piece code before completing the sale.';

            return;
        }

        /** @var User $actor */
        $actor = Auth::user();
        $distributor = $actor->distributor;

        if (! $distributor) {
            $this->scanError = 'Your account is not linked to an active distributor/store.';

            return;
        }

        $scannedLines = array_map(fn (array $row): array => [
            'unit_code' => $row['unit_code'],
            'unit_price' => round(max(0.0, (float) ($row['unit_price'] ?? 0)), 2),
        ], $this->cart);

        try {
            $sale = app(ProductUnitService::class)->recordSerializedSale(
                distributor: $distributor,
                actor: $actor,
                saleMeta: [
                    'sold_at' => now(),
                    'buyer_name' => $this->buyerName,
                    'buyer_phone' => $this->buyerPhone,
                    'payment_mode' => $this->paymentMode,
                    'payment_reference' => $this->paymentReference,
                    'discount_amount' => (float) ($this->discountAmount ?: 0),
                    'notes' => $this->notes,
                ],
                scannedLines: $scannedLines,
            );
        } catch (InvalidArgumentException $e) {
            $this->scanError = $e->getMessage();

            Notification::make()
                ->title('Sale Could Not Be Completed')
                ->body($e->getMessage())
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        $pieceCount = count($scannedLines);
        $this->cart = [];
        $this->discountAmount = 0;
        $this->buyerName = '';
        $this->buyerPhone = '';
        $this->paymentReference = '';
        $this->notes = '';

        Notification::make()
            ->title("Sale {$sale->sale_number} Logged ({$pieceCount} Piece" . ($pieceCount > 1 ? 's' : '') . ')')
            ->body('Each scanned piece is now marked Sold and deducted from your assigned stock.')
            ->success()
            ->send();

        $this->redirect(SaleResource::getUrl('view', ['record' => $sale]));
    }
}
