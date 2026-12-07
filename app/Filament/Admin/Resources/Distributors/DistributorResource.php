<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Distributors;

use App\Enums\DistributorStatus;
use App\Enums\DistributorType;
use App\Enums\UserRole;
use App\Filament\Admin\Resources\Distributors\Pages\CreateDistributor;
use App\Filament\Admin\Resources\Distributors\Pages\EditDistributor;
use App\Filament\Admin\Resources\Distributors\Pages\ListDistributors;
use App\Filament\Admin\Resources\Distributors\RelationManagers\AssignedInventoryRelationManager;
use App\Filament\Admin\Resources\Distributors\RelationManagers\SalesRelationManager;
use App\Filament\Admin\Resources\Distributors\RelationManagers\StockMovementsRelationManager;
use App\Filament\Admin\Resources\Distributors\RelationManagers\TrackedUnitsRelationManager;
use App\Models\Distributor;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\DistributorInventoryService;
use App\Services\ProductUnitService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Spatie\Permission\Models\Role;
use UnitEnum;

class DistributorResource extends Resource
{
    protected static ?string $model = Distributor::class;

    protected static string|UnitEnum|null $navigationGroup = 'Distribution';

    protected static ?string $navigationLabel = 'Distributors & Stores';

    protected static ?string $modelLabel = 'Distributor / Store';

    protected static ?string $pluralModelLabel = 'Distributors & Stores';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Distributor / Store / Salesperson Profile')
                    ->description('Register retail stores, regional distributors, or field salespeople who receive assigned inventory and log sales.')
                    ->schema([
                        TextInput::make('name')
                            ->label('Distributor / Store / Salesperson Name')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('code')
                            ->label('Partner Code')
                            ->required()
                            ->maxLength(32)
                            ->default(fn (): string => Distributor::generateNextCode())
                            ->unique(Distributor::class, 'code', ignoreRecord: true),
                        Select::make('type')
                            ->label('Channel Type')
                            ->options(collect(DistributorType::cases())->mapWithKeys(fn (DistributorType $t) => [$t->value => $t->label()]))
                            ->default(DistributorType::DISTRIBUTOR->value)
                            ->required(),
                        Select::make('status')
                            ->label('Portal Status')
                            ->options(collect(DistributorStatus::cases())->mapWithKeys(fn (DistributorStatus $s) => [$s->value => $s->label()]))
                            ->default(DistributorStatus::ACTIVE->value)
                            ->helperText('Suspended or Inactive partners are immediately blocked from logging into the Distributor Portal.')
                            ->required(),
                        TextInput::make('territory')
                            ->label('Territory / Beat / City')
                            ->placeholder('e.g. South Mumbai / Bandra West')
                            ->maxLength(255),
                        TextInput::make('commission_rate')
                            ->label('Commission / Margin (%)')
                            ->numeric()
                            ->default(0.00)
                            ->minValue(0)
                            ->maxValue(100)
                            ->suffix('%'),
                    ])->columns(2),

                Section::make('Contact & Location')
                    ->schema([
                        Grid::make(3)
                            ->schema([
                                TextInput::make('contact_person')
                                    ->label('Primary Contact Person')
                                    ->maxLength(255),
                                TextInput::make('email')
                                    ->label('Email (Also Used for Portal Login)')
                                    ->email()
                                    ->required()
                                    ->unique(Distributor::class, 'email', ignoreRecord: true),
                                TextInput::make('phone')
                                    ->label('Phone Number')
                                    ->tel()
                                    ->maxLength(32),
                            ]),
                        Grid::make(2)
                            ->schema([
                                TextInput::make('gstin')
                                    ->label('GSTIN / Tax ID (Optional)')
                                    ->maxLength(32),
                                TextInput::make('address.line_1')
                                    ->label('Street Address / Store Location'),
                            ]),
                        Grid::make(3)
                            ->schema([
                                TextInput::make('address.city')
                                    ->label('City'),
                                TextInput::make('address.state')
                                    ->label('State'),
                                TextInput::make('address.pincode')
                                    ->label('PIN Code'),
                            ]),
                        Textarea::make('notes')
                            ->label('Internal Notes')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),

                Section::make('Distributor Portal Login Credentials')
                    ->description('Automatically create a read-only inventory & sale-logging account. Credentials will be shown right after saving so you can share them.')
                    ->visibleOn('create')
                    ->schema([
                        Toggle::make('create_login_account')
                            ->label('Auto-create Distributor Portal Login Account')
                            ->default(true)
                            ->dehydrated(false)
                            ->live(),
                        TextInput::make('login_password')
                            ->label('Initial Password (Optional)')
                            ->password()
                            ->revealable()
                            ->placeholder('Leave blank to auto-generate a secure password')
                            ->helperText('Leave blank to auto-generate a password (DST-XXXX-YYYY), or set one manually.')
                            ->dehydrated(false)
                            ->visible(fn (callable $get): bool => (bool) $get('create_login_account')),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->withSum('inventories', 'quantity_on_hand')
                ->withSum('inventories', 'quantity_sold')
                ->withCount('sales')
            )
            ->columns([
                TextColumn::make('code')
                    ->label('Code')
                    ->fontFamily('mono')
                    ->badge()
                    ->color('gray')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Name / Store')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (Distributor $record): ?string => $record->contact_person ?: $record->email),
                TextColumn::make('type')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (DistributorType $state): string => $state->label())
                    ->color(fn (DistributorType $state): string => $state->color()),
                TextColumn::make('territory')
                    ->label('Territory')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('inventories_sum_quantity_on_hand')
                    ->label('On Hand')
                    ->numeric()
                    ->default(0)
                    ->badge()
                    ->color(fn ($state): string => ((int) $state) > 0 ? 'success' : 'gray')
                    ->alignEnd(),
                TextColumn::make('inventories_sum_quantity_sold')
                    ->label('Units Sold')
                    ->numeric()
                    ->default(0)
                    ->alignEnd(),
                TextColumn::make('sales_count')
                    ->label('Sales Logged')
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (DistributorStatus $state): string => $state->label())
                    ->color(fn (DistributorStatus $state): string => $state->color())
                    ->alignCenter(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->options(collect(DistributorType::cases())->mapWithKeys(fn (DistributorType $t) => [$t->value => $t->label()])),
                SelectFilter::make('status')
                    ->options(collect(DistributorStatus::cases())->mapWithKeys(fn (DistributorStatus $s) => [$s->value => $s->label()])),
            ])
            ->recordActions([
                self::makeAssignStockAction(),
                self::makeProvisionLoginAction(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            AssignedInventoryRelationManager::class,
            TrackedUnitsRelationManager::class,
            SalesRelationManager::class,
            StockMovementsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDistributors::route('/'),
            'create' => CreateDistributor::route('/create'),
            'edit' => EditDistributor::route('/{record}/edit'),
        ];
    }

    public static function getVariantOptionsWithWarehouseStock(): array
    {
        return ProductVariant::withoutGlobalScopes()
            ->with(['product', 'inventory'])
            ->where('is_active', true)
            ->orderBy('product_id')
            ->get()
            ->mapWithKeys(function (ProductVariant $variant): array {
                $productName = $variant->product?->name ?? 'Product';
                $available = $variant->getAvailableStock();
                $price = number_format((float) $variant->price, 0);

                return [
                    $variant->id => "{$productName} — {$variant->option_label} (SKU: {$variant->sku} | ₹{$price} | Warehouse: {$available})",
                ];
            })
            ->all();
    }

    public static function makeAssignStockAction(?callable $resolveDistributor = null): Action
    {
        $getDistributor = static fn (?Distributor $record = null): Distributor => $resolveDistributor ? $resolveDistributor() : $record;

        return Action::make('assignStock')
            ->label('Assign Stock')
            ->icon('heroicon-o-cube')
            ->color('success')
            ->modalHeading(fn (?Distributor $record = null): string => 'Assign Inventory — ' . $getDistributor($record)->name)
            ->modalDescription('Assign product units to this distributor/store/salesperson. They cannot edit assigned quantities and must log each sale on their portal.')
            ->modalWidth('2xl')
            ->form([
                Repeater::make('items')
                    ->label('Products to Assign')
                    ->schema([
                        Select::make('product_variant_id')
                            ->label('Product & Variant')
                            ->options(fn (): array => self::getVariantOptionsWithWarehouseStock())
                            ->searchable()
                            ->required()
                            ->columnSpan(2),
                        TextInput::make('quantity')
                            ->label('Qty')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->default(10)
                            ->required(),
                        TextInput::make('low_stock_threshold')
                            ->label('Low Stock Alert')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->default(5),
                    ])
                    ->columns(4)
                    ->defaultItems(1)
                    ->addActionLabel('Add Another Product')
                    ->required(),
                Toggle::make('deduct_from_warehouse')
                    ->label('Deduct from Central Warehouse Stock')
                    ->helperText('Recommended: keeps central warehouse and online storefront stock accurate.')
                    ->default(true),
                Toggle::make('generate_qr_labels')
                    ->label('Generate Unique QR Stickers for Each Assigned Piece')
                    ->helperText('Creates individual HNL-XXXX-YYYY codes for every unit so the distributor can scan each tin on sale.')
                    ->default(false),
                Textarea::make('notes')
                    ->label('Dispatch / Allocation Note')
                    ->placeholder('e.g. Monthly store stock allocation — Challan #CH-042')
                    ->rows(2),
            ])
            ->action(function (array $data, ?Distributor $record = null) use ($getDistributor): void {
                $distributor = $getDistributor($record);
                /** @var User $actor */
                $actor = Auth::user();
                $service = app(DistributorInventoryService::class);
                $unitService = app(ProductUnitService::class);
                $deduct = (bool) ($data['deduct_from_warehouse'] ?? true);
                $generateQr = (bool) ($data['generate_qr_labels'] ?? false);
                $notes = filled($data['notes'] ?? null) ? (string) $data['notes'] : null;

                $assignedCount = 0;
                $totalUnits = 0;
                $generatedUnitIds = [];

                try {
                    foreach (($data['items'] ?? []) as $item) {
                        $variant = ProductVariant::withoutGlobalScopes()
                            ->with('product')
                            ->findOrFail((int) $item['product_variant_id']);
                        $qty = (int) $item['quantity'];
                        $threshold = isset($item['low_stock_threshold']) && $item['low_stock_threshold'] !== ''
                            ? (int) $item['low_stock_threshold']
                            : null;

                        if ($generateQr) {
                            $batch = $unitService->generateAndAssignBatch(
                                distributor: $distributor,
                                variant: $variant,
                                quantity: $qty,
                                admin: $actor,
                                meta: ['notes' => $notes],
                                deductFromWarehouse: $deduct,
                                lowStockThreshold: $threshold,
                            );
                            foreach ($batch->units as $unit) {
                                $generatedUnitIds[] = $unit->id;
                            }
                        } else {
                            $service->assignStock(
                                distributor: $distributor,
                                variant: $variant,
                                quantity: $qty,
                                actor: $actor,
                                notes: $notes,
                                deductFromWarehouse: $deduct,
                                lowStockThreshold: $threshold,
                            );
                        }

                        $assignedCount++;
                        $totalUnits += $qty;
                    }
                } catch (InvalidArgumentException $e) {
                    Notification::make()
                        ->title('Stock Assignment Failed')
                        ->body($e->getMessage())
                        ->danger()
                        ->persistent()
                        ->send();

                    return;
                }

                $notification = Notification::make()
                    ->title($generateQr ? 'Inventory Assigned & QR Stickers Generated' : 'Inventory Assigned Successfully')
                    ->body("Assigned {$totalUnits} units across {$assignedCount} SKU(s) to {$distributor->name}.")
                    ->success();

                if (! empty($generatedUnitIds)) {
                    $idsParam = implode(',', $generatedUnitIds);
                    $notification
                        ->persistent()
                        ->actions([
                            Action::make('printAssignedStickers')
                                ->label('Print QR Stickers')
                                ->url(route('admin.unit-labels.print', ['ids' => $idsParam]), shouldOpenInNewTab: true)
                                ->button(),
                            Action::make('downloadAssignedCsv')
                                ->label('Download CSV')
                                ->url(route('admin.unit-labels.csv', ['ids' => $idsParam]), shouldOpenInNewTab: true),
                        ]);
                }

                $notification->send();
            });
    }

    public static function makeProvisionLoginAction(?callable $resolveDistributor = null): Action
    {
        $getDistributor = static fn (?Distributor $record = null): Distributor => $resolveDistributor ? $resolveDistributor() : $record;

        return Action::make('provisionLogin')
            ->label('Portal Login')
            ->icon('heroicon-o-key')
            ->color('warning')
            ->modalHeading(fn (?Distributor $record = null): string => 'Distributor Portal Login — ' . $getDistributor($record)->name)
            ->modalDescription('Create a Distributor Portal login (or reset the existing password) and display shareable credentials.')
            ->form([
                TextInput::make('email')
                    ->label('Login Email')
                    ->email()
                    ->required()
                    ->default(function (?Distributor $record = null) use ($getDistributor): string {
                        $distributor = $getDistributor($record);

                        return User::where('distributor_id', $distributor->id)
                            ->where('role', UserRole::DISTRIBUTOR)
                            ->value('email') ?? $distributor->email;
                    }),
                TextInput::make('password')
                    ->label('Password (Leave blank to auto-generate)')
                    ->password()
                    ->revealable()
                    ->placeholder('Auto-generate secure password'),
            ])
            ->action(function (array $data, ?Distributor $record = null) use ($getDistributor): void {
                $distributor = $getDistributor($record);

                try {
                    $creds = self::provisionDistributorLogin(
                        $distributor,
                        (string) $data['email'],
                        filled($data['password'] ?? null) ? (string) $data['password'] : null
                    );
                } catch (InvalidArgumentException $e) {
                    Notification::make()
                        ->title('Could Not Provision Portal Login')
                        ->body($e->getMessage())
                        ->danger()
                        ->persistent()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('Distributor Portal Credentials Ready')
                    ->body("Portal: {$creds['portal_url']} | Email: {$creds['email']} | Password: {$creds['password']}")
                    ->success()
                    ->persistent()
                    ->send();
            });
    }

    /**
     * Create or reset a Distributor Portal login User and return shareable credentials.
     *
     * @return array{portal_url: string, email: string, password: string}
     */
    public static function provisionDistributorLogin(Distributor $distributor, ?string $email = null, ?string $plainPassword = null): array
    {
        $loginEmail = strtolower(trim($email ?: $distributor->email));
        $password = filled($plainPassword)
            ? (string) $plainPassword
            : 'DST-' . Str::upper(Str::random(4)) . '-' . random_int(1000, 9999);

        $existingByDistributor = User::where('distributor_id', $distributor->id)
            ->where('role', UserRole::DISTRIBUTOR)
            ->first();

        $existingByEmail = User::where('email', $loginEmail)->first();

        if ($existingByEmail && in_array($existingByEmail->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN, UserRole::VENDOR], true)) {
            throw new InvalidArgumentException(
                "Email {$loginEmail} belongs to an existing {$existingByEmail->role->label()} account. Please use a unique email."
            );
        }

        if ($existingByEmail && $existingByDistributor && $existingByEmail->id !== $existingByDistributor->id) {
            throw new InvalidArgumentException("Email {$loginEmail} is already in use by another account.");
        }

        if ($existingByEmail && $existingByEmail->distributor_id && $existingByEmail->distributor_id !== $distributor->id) {
            throw new InvalidArgumentException("Email {$loginEmail} is already assigned to another distributor/store.");
        }

        $user = $existingByDistributor ?? $existingByEmail;

        $phoneToUse = $distributor->phone;
        if (filled($phoneToUse)) {
            $phoneTaken = User::where('phone', $phoneToUse)
                ->when($user, fn (Builder $q) => $q->where('id', '!=', $user->id))
                ->exists();
            if ($phoneTaken) {
                $phoneToUse = null;
            }
        }

        if ($user) {
            $user->fill([
                'name' => $distributor->contact_person ?: $distributor->name,
                'email' => $loginEmail,
                'phone' => $phoneToUse ?? $user->phone,
                'role' => UserRole::DISTRIBUTOR,
                'distributor_id' => $distributor->id,
                'password' => $password,
                'is_active' => true,
            ]);
            if ($user->email_verified_at === null) {
                $user->email_verified_at = now();
            }
            $user->save();
        } else {
            $user = new User([
                'name' => $distributor->contact_person ?: $distributor->name,
                'email' => $loginEmail,
                'phone' => $phoneToUse,
                'role' => UserRole::DISTRIBUTOR,
                'distributor_id' => $distributor->id,
                'password' => $password,
                'is_active' => true,
            ]);
            $user->email_verified_at = now();
            $user->save();
        }

        Role::firstOrCreate(['name' => 'distributor', 'guard_name' => 'web']);
        $user->syncRoles(['distributor']);

        $portalUrl = config('domains.panel_mode', 'domain') === 'path'
            ? url('/distributor/login')
            : 'http://' . config('domains.distributor', 'distributor.henley.com') . '/login';

        return [
            'portal_url' => $portalUrl,
            'email' => $loginEmail,
            'password' => $password,
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
