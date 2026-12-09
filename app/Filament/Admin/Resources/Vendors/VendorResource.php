<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Vendors;

use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Filament\Admin\Resources\Vendors\Pages\CreateVendor;
use App\Filament\Admin\Resources\Vendors\Pages\EditVendor;
use App\Filament\Admin\Resources\Vendors\Pages\ListVendors;
use App\Filament\Admin\Resources\Vendors\RelationManagers\InventoriesRelationManager;
use App\Filament\Admin\Resources\Vendors\RelationManagers\OrdersRelationManager;
use App\Filament\Admin\Resources\Vendors\RelationManagers\ProductsRelationManager;
use App\Filament\Admin\Resources\Vendors\RelationManagers\VendorPerformanceRelationManager;
use App\Models\User;
use App\Models\Vendor;
use App\Support\IndianStates;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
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
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use UnitEnum;

class VendorResource extends Resource
{
    protected static ?string $model = Vendor::class;

    protected static string|UnitEnum|null $navigationGroup = 'Commerce';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?string $recordTitleAttribute = 'business_name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Estate & Business Details')
                    ->description('Primary commercial credentials and revenue agreements.')
                    ->schema([
                        TextInput::make('business_name')
                            ->label('Partner Estate / Brand Name')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (string $operation, ?string $state, callable $set) {
                                if ($operation === 'create') {
                                    $set('slug', Str::slug($state ?? ''));
                                }
                            }),
                        TextInput::make('legal_name')
                            ->label('Registered Entity Name')
                            ->maxLength(255),
                        TextInput::make('slug')
                            ->required()
                            ->maxLength(255)
                            ->unique(Vendor::class, 'slug', ignoreRecord: true),
                        TextInput::make('gstin')
                            ->label('GSTIN / Tax ID')
                            ->maxLength(15)
                            ->placeholder('e.g. 19AAAAA0000A1Z5'),
                        Select::make('billing_state')
                            ->label('GST Billing State')
                            ->options(IndianStates::selectOptions())
                            ->searchable()
                            ->helperText('Origin state when vendor-wise invoicing is enabled'),
                        TextInput::make('invoice_prefix')
                            ->label('Vendor Invoice Prefix')
                            ->maxLength(12)
                            ->placeholder('e.g. V01 or DARJ')
                            ->helperText('Used for vendor sequential GST invoice numbers'),
                        TextInput::make('commission_rate')
                            ->label('Platform Commission (%)')
                            ->numeric()
                            ->default(15.00)
                            ->suffix('%')
                            ->required(),
                    ])->columns(2),

                Section::make('Contact & Botanical Estate Location')
                    ->description('Official communication and provenance address.')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                TextInput::make('email')
                                    ->label('Contact Email')
                                    ->email()
                                    ->required()
                                    ->unique(Vendor::class, 'email', ignoreRecord: true),
                                TextInput::make('phone')
                                    ->label('Phone Number')
                                    ->tel(),
                            ]),
                        TextInput::make('address.line_1')
                            ->label('Street Address / Estate Route')
                            ->placeholder('e.g. Happy Valley Tea Estate, Lebong Cart Rd'),
                        Grid::make(3)
                            ->schema([
                                TextInput::make('address.city')
                                    ->label('City / District')
                                    ->placeholder('Darjeeling'),
                                TextInput::make('address.state')
                                    ->label('State / Region')
                                    ->placeholder('West Bengal'),
                                TextInput::make('address.pincode')
                                    ->label('Pincode / Postal Code')
                                    ->placeholder('734101'),
                            ]),
                    ]),

                Section::make('Status & Estate Partnership')
                    ->schema([
                        Toggle::make('is_active')
                            ->label('Active Partner Estate')
                            ->helperText('Enable or suspend this partner estate across the marketplace')
                            ->formatStateUsing(fn (?Vendor $record): bool => $record ? $record->status === VendorStatus::APPROVED : true)
                            ->mutateDehydratedStateUsing(fn (bool $state): VendorStatus => $state ? VendorStatus::APPROVED : VendorStatus::SUSPENDED)
                            ->statePath('status'),
                        Textarea::make('notes')
                            ->label('Partnership & Terroir Notes')
                            ->placeholder('Details about estate altitude, flushes, harvest cadence, or compliance notes...')
                            ->rows(3)
                            ->columnSpanFull(),
                    ])->columns(2),

                Section::make('Vendor Portal Login Credentials')
                    ->description('Automatically create a Vendor Portal login using the Contact Email above. Credentials will be displayed immediately after saving so you can share them with the vendor.')
                    ->visibleOn('create')
                    ->schema([
                        Toggle::make('create_login_account')
                            ->label('Auto-create Vendor Portal Login Account')
                            ->default(true)
                            ->dehydrated(false)
                            ->live(),
                        TextInput::make('login_password')
                            ->label('Initial Password (Optional)')
                            ->password()
                            ->revealable()
                            ->placeholder('Leave blank to auto-generate a secure password')
                            ->helperText('Leave blank to auto-generate a strong password, or enter one manually.')
                            ->dehydrated(false)
                            ->visible(fn (callable $get): bool => (bool) $get('create_login_account')),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('business_name')
                    ->label('Estate / Business')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (Vendor $record): ?string => $record->legal_name),
                TextColumn::make('email')
                    ->label('Contact Email')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->icon('heroicon-m-envelope'),
                TextColumn::make('products_count')
                    ->counts('products')
                    ->label('Products')
                    ->sortable()
                    ->badge()
                    ->color('gray')
                    ->alignEnd(),
                TextColumn::make('orders_count')
                    ->counts('orders')
                    ->label('Orders')
                    ->sortable()
                    ->badge()
                    ->color('primary')
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (VendorStatus $state): string => match ($state) {
                        VendorStatus::APPROVED => 'Active',
                        VendorStatus::SUSPENDED => 'Suspended',
                        VendorStatus::PENDING => 'Pending',
                        VendorStatus::REJECTED => 'Rejected',
                    })
                    ->color(fn (VendorStatus $state): string => match ($state) {
                        VendorStatus::APPROVED => 'success',
                        VendorStatus::SUSPENDED => 'danger',
                        VendorStatus::PENDING => 'warning',
                        VendorStatus::REJECTED => 'gray',
                    })
                    ->alignCenter(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        VendorStatus::APPROVED->value => 'Active',
                        VendorStatus::SUSPENDED->value => 'Suspended',
                        VendorStatus::PENDING->value => 'Pending Review',
                        VendorStatus::REJECTED->value => 'Rejected',
                    ]),
            ])
            ->recordActions([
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
            ProductsRelationManager::class,
            InventoriesRelationManager::class,
            OrdersRelationManager::class,
            VendorPerformanceRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVendors::route('/'),
            'create' => CreateVendor::route('/create'),
            'edit' => EditVendor::route('/{record}/edit'),
        ];
    }

    public static function makeProvisionLoginAction(?callable $resolveVendor = null): Action
    {
        $getVendor = static fn (?Vendor $record = null): Vendor => $resolveVendor ? $resolveVendor() : $record;

        return Action::make('provisionLogin')
            ->label('Portal Login')
            ->icon('heroicon-o-key')
            ->color('warning')
            ->modalHeading(fn (?Vendor $record = null): string => 'Vendor Portal Login — ' . $getVendor($record)->business_name)
            ->modalDescription('Create a new vendor login account (or reset the existing vendor password) and display the credentials to share with the vendor.')
            ->form([
                TextInput::make('email')
                    ->label('Login Email')
                    ->email()
                    ->required()
                    ->default(function (?Vendor $record = null) use ($getVendor): string {
                        $vendor = $getVendor($record);

                        return User::where('vendor_id', $vendor->id)
                            ->where('role', UserRole::VENDOR)
                            ->value('email') ?? $vendor->email;
                    }),
                TextInput::make('password')
                    ->label('Password (Leave blank to auto-generate)')
                    ->password()
                    ->revealable()
                    ->placeholder('Auto-generate secure password'),
            ])
            ->action(function (array $data, ?Vendor $record = null) use ($getVendor): void {
                $vendor = $getVendor($record);

                try {
                    $creds = self::provisionVendorLogin(
                        $vendor,
                        (string) $data['email'],
                        filled($data['password'] ?? null) ? (string) $data['password'] : null
                    );
                } catch (\InvalidArgumentException $e) {
                    Notification::make()
                        ->title('Could Not Provision Vendor Login')
                        ->body($e->getMessage())
                        ->danger()
                        ->persistent()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('Vendor Portal Credentials Ready')
                    ->body("Portal: {$creds['portal_url']} | Email: {$creds['email']} | Password: {$creds['password']}")
                    ->success()
                    ->persistent()
                    ->send();
            });
    }

    /**
     * Create or update a Vendor Portal login User for the given Vendor and return shareable credentials.
     *
     * @return array{portal_url: string, email: string, password: string}
     */
    public static function provisionVendorLogin(Vendor $vendor, ?string $email = null, ?string $plainPassword = null): array
    {
        $loginEmail = strtolower(trim($email ?: $vendor->email));
        $password = filled($plainPassword)
            ? (string) $plainPassword
            : 'HNL-' . Str::upper(Str::random(4)) . '-' . random_int(1000, 9999);

        $existingByVendor = User::where('vendor_id', $vendor->id)
            ->where('role', UserRole::VENDOR)
            ->first();

        $existingByEmail = User::where('email', $loginEmail)->first();

        if ($existingByEmail && in_array($existingByEmail->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN], true)) {
            throw new \InvalidArgumentException("Email {$loginEmail} belongs to an Admin account. Please choose a different email for this vendor.");
        }

        if ($existingByEmail && $existingByVendor && $existingByEmail->id !== $existingByVendor->id) {
            throw new \InvalidArgumentException("Email {$loginEmail} is already in use by another account. Please choose a unique vendor login email.");
        }

        if ($existingByEmail && $existingByEmail->vendor_id && $existingByEmail->vendor_id !== $vendor->id) {
            throw new \InvalidArgumentException("Email {$loginEmail} is already assigned to another vendor.");
        }

        $user = $existingByVendor ?? $existingByEmail;

        if ($user) {
            $user->fill([
                'name' => $vendor->business_name,
                'email' => $loginEmail,
                'phone' => $vendor->phone ?? $user->phone,
                'role' => UserRole::VENDOR,
                'vendor_id' => $vendor->id,
                'password' => $password,
                'is_active' => true,
            ]);
            if ($user->email_verified_at === null) {
                $user->email_verified_at = now();
            }
            $user->save();
        } else {
            $user = new User([
                'name' => $vendor->business_name,
                'email' => $loginEmail,
                'phone' => $vendor->phone,
                'role' => UserRole::VENDOR,
                'vendor_id' => $vendor->id,
                'password' => $password,
                'is_active' => true,
            ]);
            $user->email_verified_at = now();
            $user->save();
        }

        if (Role::where('name', 'vendor')->exists()) {
            $user->syncRoles(['vendor']);
        }

        $portalUrl = config('domains.panel_mode', 'domain') === 'path'
            ? url('/vendor/login')
            : 'http://' . config('domains.vendor', 'vendor.henley.com') . '/login';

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
