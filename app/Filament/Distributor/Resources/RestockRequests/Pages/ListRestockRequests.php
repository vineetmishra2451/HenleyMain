<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Resources\RestockRequests\Pages;

use App\Enums\RestockRequestStatus;
use App\Filament\Distributor\Resources\RestockRequests\RestockRequestResource;
use App\Models\DistributorRestockRequest;
use App\Models\ProductVariant;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;

class ListRestockRequests extends ListRecords
{
    protected static string $resource = RestockRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newRestockRequest')
                ->label('New Restock Request')
                ->icon('heroicon-o-plus-circle')
                ->color('primary')
                ->form([
                    Select::make('product_variant_id')
                        ->label('Product & Variant')
                        ->options(fn (): array => ProductVariant::withoutGlobalScopes()
                            ->with('product')
                            ->where('is_active', true)
                            ->orderBy('product_id')
                            ->get()
                            ->mapWithKeys(fn (ProductVariant $v): array => [
                                $v->id => ($v->product?->name ?? 'Product') . " — {$v->option_label} (SKU: {$v->sku})",
                            ])
                            ->all())
                        ->searchable()
                        ->required(),
                    TextInput::make('requested_quantity')
                        ->label('Quantity Needed')
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->default(20)
                        ->required(),
                    Textarea::make('notes')
                        ->label('Notes for Henley Admin (Optional)')
                        ->rows(2),
                ])
                ->action(function (array $data): void {
                    $user = Auth::user();

                    DistributorRestockRequest::create([
                        'distributor_id' => $user->distributor_id,
                        'product_variant_id' => (int) $data['product_variant_id'],
                        'requested_by_user_id' => $user->id,
                        'requested_quantity' => (int) $data['requested_quantity'],
                        'status' => RestockRequestStatus::PENDING,
                        'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
                    ]);

                    Notification::make()
                        ->title('Restock Request Submitted')
                        ->body('Henley Admin will review your request and assign stock.')
                        ->success()
                        ->send();
                }),
        ];
    }
}
