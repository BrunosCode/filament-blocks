<?php

namespace BrunosCode\FilamentBlocks\RelationManagers;

use BrunosCode\Blocks\BlockData;
use BrunosCode\Blocks\Models\Block;
use BrunosCode\Blocks\Support\BlockRegistry;
use BrunosCode\Blocks\UnknownBlock;
use BrunosCode\FilamentBlocks\Schema\BlockSchema;
use BrunosCode\FilamentBlocks\State\BlockFormState;
use BrunosCode\FilamentBlocks\Tables\Columns\BlockTypeColumn;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * The blocks of a record, sortable by drag and drop. "Add block" lists the
 * registered types; each type opens its own form, generated from the block
 * class. The type of an existing block cannot be changed.
 */
class BlocksRelationManager extends RelationManager
{
    protected static string $relationship = 'blocks';

    /**
     * The property shown in the "Content" column, read in the current locale.
     */
    protected static ?string $previewProperty = 'title';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return static::$title ?? __('filament-blocks::blocks.title');
    }

    /**
     * The block classes that can be added here; all the registered ones by default.
     *
     * @return array<string, class-string<BlockData>>
     */
    protected function blockClasses(): array
    {
        return app(BlockRegistry::class)->all();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(function (?Model $record): array {
            $class = $record instanceof Block ? app(BlockRegistry::class)->classFor($record->blockType()) : null;

            return $class === null ? [] : BlockSchema::for($class)->components();
        });
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $this->withTranslations($query))
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->columns([
                BlockTypeColumn::make()->label(__('filament-blocks::blocks.type')),
                TextColumn::make('preview')
                    ->label(__('filament-blocks::blocks.content'))
                    ->state(fn (Block $record): ?string => $this->preview($record))
                    ->placeholder('—')
                    ->limit(60),
            ])
            ->filters($this->usesSoftDeletes() ? [TrashedFilter::make()] : [])
            ->headerActions([$this->createActions()])
            ->recordActions(array_values(array_filter([
                $this->editAction(),
                DeleteAction::make(),
                $this->usesSoftDeletes() ? RestoreAction::make() : null,
                $this->usesSoftDeletes() ? ForceDeleteAction::make() : null,
            ])))
            ->toolbarActions([
                BulkActionGroup::make(array_values(array_filter([
                    DeleteBulkAction::make(),
                    $this->usesSoftDeletes() ? RestoreBulkAction::make() : null,
                    $this->usesSoftDeletes() ? ForceDeleteBulkAction::make() : null,
                ]))),
            ]);
    }

    /**
     * One create action per block type, grouped under "Add block".
     */
    protected function createActions(): ActionGroup
    {
        $registry = app(BlockRegistry::class);
        $actions = [];

        $classes = $this->blockClasses();
        uasort($classes, fn (string $a, string $b): int => strnatcasecmp(
            $registry->metadataFor($a)->label ?? $registry->keyFor($a),
            $registry->metadataFor($b)->label ?? $registry->keyFor($b),
        ));

        foreach ($classes as $key => $class) {
            $metadata = $registry->metadataFor($class);

            $actions[] = $this->configureBlockAction(CreateAction::make('create_'.Str::snake($key)))
                ->label($metadata->label ?? Str::headline($key))
                ->icon($metadata->icon)
                ->modalHeading(__('filament-blocks::blocks.create_heading', ['type' => $metadata->label ?? Str::headline($key)]))
                ->schema(fn (): array => BlockSchema::for($class)->components())
                ->using(function (array $data, RelationManager $livewire) use ($key): Model {
                    /** @var Block $block */
                    $block = $livewire->getRelationship()->make(['type' => $key]);

                    BlockFormState::apply($block, $data, self::modalStatePath($livewire));
                    $block->save();

                    return $block;
                });
        }

        return ActionGroup::make($actions)
            ->label(__('filament-blocks::blocks.add'))
            ->icon('heroicon-m-plus')
            ->button();
    }

    protected function editAction(): EditAction
    {
        return $this->configureBlockAction(EditAction::make())
            ->visible(fn (Model $record): bool => ! (method_exists($record, 'trashed') && $record->trashed())
                && app(BlockRegistry::class)->classFor($record instanceof Block ? $record->blockType() : null) !== null)
            ->fillForm(fn (Block $record): array => BlockFormState::fromRecord($record))
            ->using(function (Block $record, array $data, RelationManager $livewire): Model {
                BlockFormState::apply($record, $data, self::modalStatePath($livewire));
                $record->save();

                return $record;
            });
    }

    /**
     * Shared settings of the create and edit modals.
     *
     * @template TAction of Action
     *
     * @param  TAction  $action
     * @return TAction
     */
    protected function configureBlockAction(Action $action): Action
    {
        return $action->slideOver()->modalWidth('5xl');
    }

    /**
     * Loads the translations of the current locale and of the fallback one, read by the preview column.
     *
     * @param  Builder<Block>  $query
     * @return Builder<Block>
     */
    protected function withTranslations(Builder $query): Builder
    {
        return $query->withTranslations(app()->getLocale());
    }

    protected function preview(Block $block): ?string
    {
        $property = static::$previewProperty;
        $data = $property === null ? null : $block->dataFor(app()->getLocale());

        if ($data === null || $data instanceof UnknownBlock || ! property_exists($data, (string) $property)) {
            return null;
        }

        $value = $data->{$property};

        return is_scalar($value) ? strip_tags((string) $value) : null;
    }

    protected function usesSoftDeletes(): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($this->getRelationship()->getRelated()), true);
    }

    /**
     * The state path of the open modal form, for the validation errors.
     */
    private static function modalStatePath(RelationManager $livewire): string
    {
        return 'mountedActions.'.array_key_last($livewire->mountedActions ?? [0]).'.data';
    }
}
