<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\DistributorSales\Pages;

use App\Filament\Admin\Resources\DistributorSales\DistributorSaleResource;
use App\Models\DistributorSale;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListDistributorSales extends ListRecords
{
    protected static string $resource = DistributorSaleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')
                ->label('Export Sales CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(function (): StreamedResponse {
                    $filename = 'henley-distributor-sales-' . now()->format('Y-m-d') . '.csv';

                    return response()->streamDownload(function (): void {
                        $out = fopen('php://output', 'w');
                        fputcsv($out, [
                            'Receipt #',
                            'Date',
                            'Distributor Code',
                            'Distributor / Store',
                            'Channel Type',
                            'Territory',
                            'Buyer Name',
                            'Buyer Phone',
                            'Payment Mode',
                            'Payment Ref',
                            'Subtotal (INR)',
                            'Discount (INR)',
                            'Total (INR)',
                            'Status',
                        ]);

                        DistributorSale::withoutGlobalScopes()
                            ->with('distributor')
                            ->latest('sold_at')
                            ->chunk(200, function ($sales) use ($out): void {
                                foreach ($sales as $sale) {
                                    fputcsv($out, [
                                        $sale->sale_number,
                                        $sale->sold_at?->format('Y-m-d H:i:s'),
                                        $sale->distributor?->code,
                                        $sale->distributor?->name,
                                        $sale->distributor?->type?->label(),
                                        $sale->distributor?->territory,
                                        $sale->buyer_name,
                                        $sale->buyer_phone,
                                        $sale->payment_mode?->label(),
                                        $sale->payment_reference,
                                        $sale->subtotal,
                                        $sale->discount_amount,
                                        $sale->total_amount,
                                        $sale->status?->label(),
                                    ]);
                                }
                            });

                        fclose($out);
                    }, $filename, ['Content-Type' => 'text/csv']);
                }),
        ];
    }
}
