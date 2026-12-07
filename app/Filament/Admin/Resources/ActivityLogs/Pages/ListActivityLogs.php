<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ActivityLogs\Pages;

use App\Filament\Admin\Resources\ActivityLogs\ActivityLogResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Spatie\Activitylog\Models\Activity;

class ListActivityLogs extends ListRecords
{
    protected static string $resource = ActivityLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('clearLogs')
                ->label('Clear Log History')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->modalHeading('Clear Audit & Activity Log History')
                ->modalDescription('Permanently delete audit log records. This action cannot be undone.')
                ->modalSubmitActionLabel('Delete Logs')
                ->form([
                    Select::make('scope')
                        ->label('Logs to Delete')
                        ->options([
                            'all' => 'All Audit & Activity Logs',
                            '7' => 'Logs older than 7 days',
                            '30' => 'Logs older than 30 days',
                            '90' => 'Logs older than 90 days',
                        ])
                        ->default('all')
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $scope = (string) ($data['scope'] ?? 'all');

                    $query = Activity::query();
                    if ($scope !== 'all') {
                        $query->where('created_at', '<', now()->subDays((int) $scope));
                    }

                    $deleted = $query->delete();

                    Notification::make()
                        ->title('Audit Log History Cleared')
                        ->body("Deleted {$deleted} audit log " . ($deleted === 1 ? 'entry' : 'entries') . '.')
                        ->success()
                        ->send();
                }),
        ];
    }
}
