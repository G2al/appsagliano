<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\ChecksPanelModules;
use App\Filament\Resources\DestinationResource\Pages;
use App\Models\Destination;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;

class DestinationResource extends Resource
{
    use ChecksPanelModules;

    protected static ?string $model = Destination::class;

    protected static ?string $navigationIcon = 'heroicon-o-map-pin';

    protected static ?string $navigationLabel = 'Destinazioni';

    protected static ?string $modelLabel = 'Destinazione';

    protected static ?string $pluralLabel = 'Destinazioni';

    protected static ?string $navigationGroup = 'Impostazioni';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->label('Nome / riferimento')->required()->maxLength(100)
                ->mutateStateForValidationUsing(fn (?string $state) => trim($state ?? '')),
            Forms\Components\TextInput::make('city')->label('Comune')->required()->maxLength(80)->live(onBlur: true)
                ->mutateStateForValidationUsing(fn (?string $state) => trim($state ?? '')),
            Forms\Components\TextInput::make('address')->label('Via e numero civico')->required()->maxLength(150)
                ->mutateStateForValidationUsing(fn (?string $state) => trim($state ?? ''))
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Forms\Get $get) => $rule->where('city', trim($get('city') ?? ''))),
            Forms\Components\Toggle::make('needs_review')->label('Indirizzo da verificare')->default(false),
            Forms\Components\Textarea::make('notes')->label('Note di verifica')->maxLength(1000)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->columns([
            Tables\Columns\TextColumn::make('name')->label('Nome')->searchable()->sortable(),
            Tables\Columns\TextColumn::make('city')->label('Comune')->searchable()->sortable(),
            Tables\Columns\TextColumn::make('address')->label('Indirizzo')->searchable()->wrap(),
            Tables\Columns\IconColumn::make('needs_review')->label('Da verificare')->boolean(),
            Tables\Columns\TextColumn::make('notes')->label('Note')->wrap(),
        ])->filters([
            Tables\Filters\TernaryFilter::make('needs_review')->label('Da verificare'),
        ])->actions([
            Tables\Actions\EditAction::make(),
            Tables\Actions\DeleteAction::make(),
        ])->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDestinations::route('/'),
            'create' => Pages\CreateDestination::route('/create'),
            'edit' => Pages\EditDestination::route('/{record}/edit'),
        ];
    }

    public static function canViewAny(): bool
    {
        return static::currentUserCanAccessModules([User::PANEL_MODULE_TRIPS]);
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }
}
