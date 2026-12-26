<?php

namespace App\Filament\Resources;

use App\Enums\WatchType;
use App\Filament\Resources\WatchResource\Pages\CreateWatch;
use App\Filament\Resources\WatchResource\Pages\EditWatch;
use App\Filament\Resources\WatchResource\Pages\ListWatches;
use App\Models\Watch;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class WatchResource extends Resource
{
    protected static ?string $model = Watch::class;

    protected static ?int $navigationSort = 20;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-eye';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Watch')
                    ->description(__('A Watch defines what to track and when to alert.'))
                    ->schema([
                        Select::make('type')
                            ->label('Type')
                            ->options(WatchType::class)
                            ->required()
                            ->default(WatchType::Product->value),
                        TextInput::make('name')
                            ->label('Name')
                            ->required()
                            ->maxLength(255),
                        Toggle::make('is_active')
                            ->label('Active')
                            ->default(true),
                    ])->columns(3),

                Section::make('Config')
                    ->description(__('Type-specific payload: urls, keywords, filters, top_n, brand, feeds, etc.'))
                    ->schema([
                        KeyValue::make('config')
                            ->label('Config')
                            ->keyLabel('Key')
                            ->valueLabel('Value')
                            ->reorderable(),
                    ]),

                Section::make('Rules')
                    ->description(__('max_price, min_pct_below_30d, min_pct_below_90d, record_low_only, store_allowlist (comma), channels (comma), cooldown_minutes.'))
                    ->schema([
                        KeyValue::make('rules')
                            ->label('Rules')
                            ->keyLabel('Rule')
                            ->valueLabel('Value')
                            ->reorderable(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->badge()
                    ->sortable(),
                IconColumn::make('is_active')
                    ->boolean()
                    ->label('Active'),
                TextColumn::make('last_alerted_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('type')
                    ->options(WatchType::class),
                TernaryFilter::make('is_active')
                    ->label('Active'),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->modifyQueryUsing(function (Builder $query) {
                $query->currentUser();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWatches::route('/'),
            'create' => CreateWatch::route('/create'),
            'edit' => EditWatch::route('/{record}/edit'),
        ];
    }
}
