<?php

namespace App\Filament\Resources\ActivityLogs;

use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Spatie\Activitylog\Models\Activity;

/** Read-only audit trail for head and superuser (spec §3, gate `view-audit-log`). */
class ActivityLogResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $slug = 'activity-logs';

    protected static ?string $modelLabel = 'catatan aktivitas';

    protected static ?string $pluralModelLabel = 'catatan aktivitas';

    protected static ?string $navigationLabel = 'Catatan aktivitas';

    protected static ?int $navigationSort = 95;

    public static function canViewAny(): bool
    {
        return Gate::allows('view-audit-log');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('causer'))
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('causer.name')->label('Pelaku')->placeholder('Sistem'),
                TextColumn::make('event')->label('Kejadian')->badge()->searchable(),
                TextColumn::make('subject_type')->label('Objek')->formatStateUsing(fn (?string $state) => $state === null ? '-' : class_basename($state)),
                TextColumn::make('description')->label('Keterangan')->wrap()->limit(80),
                TextColumn::make('properties.via')->label('Lewat')->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('event')->label('Kejadian')->options(fn () => Activity::query()->distinct()->orderBy('event')->pluck('event', 'event')->filter()->all()),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListActivityLogs::route('/')];
    }
}
