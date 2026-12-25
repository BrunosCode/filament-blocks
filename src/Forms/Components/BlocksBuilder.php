<?php

namespace BrunosCode\FilamentBlocks\Forms\Components;

use BrunosCode\Blocks\BlockData;
use BrunosCode\Blocks\Models\Block;
use BrunosCode\Blocks\Support\BlockModel;
use BrunosCode\Blocks\Support\BlockRegistry;
use BrunosCode\Blocks\Support\Locales;
use BrunosCode\FilamentBlocks\Schema\BlockSchema;
use BrunosCode\FilamentBlocks\State\BlockFormState;
use BrunosCode\FilamentBlocks\State\TemporaryCopy;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block as BuilderBlock;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use LogicException;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * The blocks of a record inside its own form: added, edited, moved and deleted
 * in place, and saved together with the record. The model of the form uses the
 * HasBlocks trait.
 *
 * The state is the one of a Filament builder, keyed by `record-{id}` for the
 * saved blocks. Blocks whose type is not registered are not listed, and are
 * left as they are.
 *
 * Next to it, `{name}_loaded` holds a fingerprint of each block as it was when
 * the form was filled: it tells the blocks deleted here from those added by
 * somebody else, and shows which ones changed in the meantime.
 */
class BlocksBuilder extends Builder
{
    /** The six dots of a drag handle, which Heroicons does not have. */
    protected const string DRAG_ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><circle cx="7" cy="4" r="1.5"/><circle cx="13" cy="4" r="1.5"/><circle cx="7" cy="10" r="1.5"/><circle cx="13" cy="10" r="1.5"/><circle cx="7" cy="16" r="1.5"/><circle cx="13" cy="16" r="1.5"/></svg>';

    /** @var list<string>|Closure|null */
    protected array|Closure|null $types = null;

    protected string|Closure|null $previewProperty = 'title';

    /** @var Collection<string, Block>|null */
    protected ?Collection $existingBlocks = null;

    /** @var Collection<string, Block>|null */
    protected ?Collection $deletedBlocks = null;

    public static function getDefaultName(): ?string
    {
        return 'blocks';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-blocks::blocks.title'));
        $this->addActionLabel(__('filament-blocks::blocks.add'));
        $this->blocks(fn (): array => $this->makeBuilderBlocks());
        $this->blockNumbers(false);
        $this->blockIcons();
        $this->truncateBlockLabel(false);
        $this->collapsed();
        $this->cloneable();
        $this->columnSpanFull();

        // New blocks go at the end and are dragged into place.
        $this->addBetweenAction(fn (Action $action): Action => $action->visible(false));
        $this->reorderAction(fn (Action $action): Action => $action
            ->icon(new HtmlString(self::DRAG_ICON))
            ->extraAttributes(['style' => 'cursor: grab']));

        // Only an open block can be deleted; `isCollapsed` is the Alpine state of the item.
        $this->deleteAction(fn (Action $action): Action => $action->extraAttributes(['x-show' => '! isCollapsed']));

        $this->cloneAction(fn (Action $action): Action => $action->action(
            fn (array $arguments, BlocksBuilder $component) => $component->duplicateItem((string) $arguments['item']),
        ));

        $this->registerActions([fn (BlocksBuilder $component): Action => $component->makeRestoreAction()]);
        $this->hintAction(fn (BlocksBuilder $component): ?Action => $component->getAction('restoreBlocks'));

        // The keys tell which record an item belongs to: they must not be regenerated.
        $this->afterStateHydrated(null);
        $this->loadStateFromRelationshipsUsing(static fn (BlocksBuilder $component) => $component->loadBlocks());
        $this->beforeStateDehydrated(static fn (BlocksBuilder $component) => $component->validateBlocks());
        $this->saveRelationshipsUsing(static fn (BlocksBuilder $component) => $component->saveBlocks());
        $this->dehydrated(false);
    }

    /**
     * The types that can be added here; all the registered ones by default.
     * Blocks of other types already on the record can still be edited.
     *
     * @param  list<string>|Closure|null  $types
     */
    public function types(array|Closure|null $types): static
    {
        $this->types = $types;

        return $this;
    }

    /**
     * The property shown next to the type of a block, read in the fallback
     * locale; null for none.
     */
    public function previewProperty(string|Closure|null $property): static
    {
        $this->previewProperty = $property;

        return $this;
    }

    /**
     * @return array<BuilderBlock>
     */
    public function getBlockPickerBlocks(): array
    {
        $types = $this->evaluate($this->types);
        $blocks = parent::getBlockPickerBlocks();

        return $types === null
            ? $blocks
            : array_filter($blocks, fn (BuilderBlock $block): bool => in_array($block->getName(), $types, true));
    }

    /**
     * @return array<Schema>
     */
    public function getDefaultChildSchemas(): array
    {
        $items = parent::getDefaultChildSchemas();

        // Without a model of its own, an item would load and save the files of the owner.
        foreach ($items as $key => $item) {
            $item->model($this->blockFor((string) $key) ?? BlockModel::className());
        }

        return $items;
    }

    /**
     * The blocks as they are in the form now, valid or not and in their order,
     * for a preview: the values have the shape that BlockFormState::apply() takes.
     *
     * @return array<string, array{id: int|null, type: string, state: array<string, mixed>}>
     */
    public function getDraftBlocks(): array
    {
        $drafts = [];

        foreach ($this->getItems() as $key => $item) {
            $drafts[(string) $key] = [
                'id' => $this->blockFor((string) $key)?->getKey(),
                'type' => $this->itemType((string) $key),
                'state' => $item->getStateSnapshot(),
            ];
        }

        return $drafts;
    }

    protected function loadBlocks(): void
    {
        $this->forgetBlocks();
        $this->clearCachedChildSchemas();

        $blocks = $this->existingBlocks()->filter(fn (Block $block): bool => $this->isRegistered($block));

        $this->setLoadedVersions($blocks->map(fn (Block $block): string => $this->version($block))->all());
        $this->state($blocks
            ->map(fn (Block $block): array => [
                'type' => $block->blockType(),
                'data' => BlockFormState::fromRecord($block),
            ])
            ->all());
    }

    /**
     * Runs the rules of the block classes on every block before anything is
     * saved: a record must not be stored with only some of its blocks. Then
     * stops once if somebody else changed the blocks after the form was opened.
     *
     * @throws ValidationException
     */
    protected function validateBlocks(): void
    {
        $errors = [];

        foreach ($this->getItems() as $key => $item) {
            $existing = $this->blockFor((string) $key);
            $block = $existing === null ? $this->makeBlock((string) $key) : clone $existing;

            try {
                BlockFormState::apply($block, $item->getState(shouldCallHooksBefore: false), (string) $item->getStatePath());
            } catch (ValidationException $exception) {
                $errors = [...$errors, ...$exception->errors()];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $this->stopOnChangesBySomebodyElse();
    }

    /**
     * Saving again overwrites those changes: the form keeps what was written in it.
     *
     * @throws ValidationException
     */
    protected function stopOnChangesBySomebodyElse(): void
    {
        $this->forgetBlocks();

        $loaded = $this->loadedVersions();
        $current = [];
        $changed = [];

        foreach ($loaded as $key => $version) {
            $block = $this->existingBlocks()->get($key);
            $current[$key] = $block === null ? null : $this->version($block);

            if ($current[$key] === $version || ($block === null && ! array_key_exists($key, $this->getRawState() ?? []))) {
                continue;
            }

            $block ??= $this->deletedBlocks()->get($key);
            $changed[] = $block === null ? $this->stateLabel($key) : $this->blockLabel($block);
        }

        if ($changed === []) {
            return;
        }

        $this->setLoadedVersions($current);

        $message = __('filament-blocks::blocks.changed_body', ['blocks' => implode(', ', $changed)]);

        Notification::make()
            ->title(__('filament-blocks::blocks.changed_title'))
            ->body(e($message))
            ->warning()
            ->persistent()
            ->send();

        throw ValidationException::withMessages([(string) $this->getStatePath() => $message]);
    }

    protected function saveBlocks(): void
    {
        $this->forgetBlocks();
        $items = $this->getItems();

        $untouched = $this->existingBlocks()->reject(fn (Block $block): bool => $this->isRegistered($block));
        $removed = $this->existingBlocks()->diffKeys($untouched)->diffKeys($items);
        $loaded = $this->loadedVersions();

        // The blocks that the form never had were added by somebody else: they stay.
        $removed->intersectByKeys($loaded)->each(fn (Block $block) => $block->delete());
        $addedElsewhere = $removed->diffKeys($loaded);

        $usedPositions = $untouched->map(fn (Block $block): int => $block->sort_order)->all();
        $position = 0;
        $nextPosition = function () use (&$position, $usedPositions): int {
            do {
                $position++;
            } while (in_array($position, $usedPositions, true));

            return $position;
        };

        foreach ($items as $key => $item) {
            $existing = $this->blockFor((string) $key);
            $block = $existing ?? $this->makeBlock((string) $key);

            BlockFormState::apply($block, $item->getState(shouldCallHooksBefore: false), (string) $item->getStatePath());
            $block->setAttribute('sort_order', $nextPosition());
            $this->isDeleted($block) && method_exists($block, 'restore') ? $block->restore() : $block->save();

            // The files of the blocks that already existed were saved before this method.
            if ($existing === null) {
                $item->model($block)->saveRelationships();
            }
        }

        foreach ($addedElsewhere as $block) {
            $block->update(['sort_order' => $nextPosition()]);
        }

        $this->getRecord()?->unsetRelation('blocks');
    }

    /**
     * Puts a copy right after the block, with a copy of its files.
     */
    protected function duplicateItem(string $key): void
    {
        $items = $this->getRawState() ?? [];

        if (! array_key_exists($key, $items)) {
            return;
        }

        $copy = $items[$key];

        foreach ($this->copyFiles($key) as $path => $files) {
            data_set($copy, "data.{$path}", $files);
        }

        $position = (int) array_search($key, array_map(strval(...), array_keys($items)), true) + 1;

        $this->rawState([
            ...array_slice($items, 0, $position, true),
            $this->generateUuid() ?? (string) Str::uuid() => $copy,
            ...array_slice($items, $position, null, true),
        ]);

        $this->collapsed(false, shouldMakeComponentCollapsible: false);
        $this->callAfterStateUpdated();

        if ($this->shouldPartiallyRenderAfterActionsCalled()) {
            $this->partiallyRender();
        }
    }

    /**
     * @return array<string, array<string, TemporaryUploadedFile>> by state path, relative to the block
     */
    protected function copyFiles(string $key): array
    {
        $item = $this->getItems()[$key] ?? null;
        $copies = [];

        foreach ($item?->getFlatComponents(withHidden: true) ?? [] as $upload) {
            if (! $upload instanceof SpatieMediaLibraryFileUpload) {
                continue;
            }

            $block = $this->blockFor($key);
            $path = Str::after((string) $upload->getStatePath(), $item->getStatePath().'.');
            $copies[$path] = [];

            foreach (Arr::wrap($upload->getRawState()) as $file) {
                // The state comes from the browser: only the files of this block are copied.
                $file = is_string($file) && $block instanceof HasMedia
                    ? $block->getMedia($upload->getCollection() ?? 'default')->firstWhere('uuid', $file)
                    : $file;
                $copy = $file instanceof Media || $file instanceof TemporaryUploadedFile ? TemporaryCopy::of($file) : null;

                if ($copy !== null) {
                    $copies[$path][(string) Str::uuid()] = $copy;
                }
            }
        }

        return $copies;
    }

    /**
     * Lists the deleted blocks, also those deleted in the form and not saved
     * yet, and puts the chosen ones back at the end of the form.
     */
    protected function makeRestoreAction(): Action
    {
        return Action::make('restoreBlocks')
            ->label(__('filament-blocks::blocks.deleted'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('gray')
            ->modalDescription(__('filament-blocks::blocks.deleted_description'))
            ->modalSubmitActionLabel(__('filament-blocks::blocks.restore'))
            ->modalWidth('lg')
            ->visible(fn (BlocksBuilder $component): bool => ! $component->isDisabled() && $component->hasRestorableBlocks())
            ->schema(fn (BlocksBuilder $component): array => [
                CheckboxList::make('blocks')
                    ->hiddenLabel()
                    ->required()
                    ->options($component->restorableBlocks()->map(fn (Block $block): string => $component->blockLabel($block))->all())
                    ->descriptions($component->restorableBlocks()->map(fn (Block $block): string => $component->deletionLabel($block))->all()),
            ])
            ->action(fn (array $data, BlocksBuilder $component) => $component->restoreItems($data['blocks']));
    }

    /**
     * @param  list<string>  $keys
     */
    protected function restoreItems(array $keys): void
    {
        foreach ($this->restorableBlocks()->only($keys) as $key => $block) {
            $this->rawState([...($this->getRawState() ?? []), $key => ['type' => $block->blockType(), 'data' => []]]);
            $this->getChildSchema($key)?->fill(BlockFormState::fromRecord($block));
        }

        $this->callAfterStateUpdated();

        if ($this->shouldPartiallyRenderAfterActionsCalled()) {
            $this->partiallyRender();
        }
    }

    protected function hasRestorableBlocks(): bool
    {
        if (! $this->getRecord()?->exists) {
            return false;
        }

        $items = $this->getRawState() ?? [];

        if (array_diff_key($this->loadedVersions(), $items) !== []) {
            return $this->restorableBlocks()->isNotEmpty();
        }

        // Runs at every render: a query without the contents of the blocks.
        return $this->usesSoftDeletes() && $this->deletedBlocksQuery()
            ->whereIn('type', array_keys(app(BlockRegistry::class)->all()))
            ->pluck('id')
            ->contains(fn (int|string $id): bool => ! array_key_exists("record-{$id}", $items));
    }

    /**
     * @return Collection<string, Block>
     */
    protected function restorableBlocks(): Collection
    {
        return $this->existingBlocks()
            ->intersectByKeys($this->loadedVersions())
            ->union($this->deletedBlocks())
            ->diffKeys($this->getRawState() ?? [])
            ->filter(fn (Block $block): bool => $this->isRegistered($block));
    }

    protected function deletionLabel(Block $block): string
    {
        return $this->isDeleted($block)
            ? __('filament-blocks::blocks.deleted_at', ['date' => $block->getAttribute('deleted_at')?->isoFormat('LLL')])
            : __('filament-blocks::blocks.deleted_unsaved');
    }

    /**
     * @return list<BuilderBlock>
     */
    protected function makeBuilderBlocks(): array
    {
        $registry = app(BlockRegistry::class);
        $blocks = [];

        foreach ($registry->all() as $type => $class) {
            $metadata = $registry->metadataFor($class);
            $label = $metadata->label ?? Str::headline($type);

            $blocks[$label.$type] = BuilderBlock::make($type)
                ->label(fn (?array $state = null): string => $this->itemLabel($class, $label, $state))
                ->icon($metadata->icon)
                ->schema(fn (): array => BlockSchema::for($class)->components());
        }

        ksort($blocks, SORT_NATURAL | SORT_FLAG_CASE);

        return array_values($blocks);
    }

    /**
     * @param  class-string<BlockData>  $class
     * @param  array<string, mixed>|null  $state
     */
    protected function itemLabel(string $class, string $label, ?array $state): string
    {
        $property = $this->evaluate($this->previewProperty);

        if ($state === null || $property === null) {
            return $label;
        }

        $value = data_get($state, 'translations.'.Locales::fallback().".{$property}") ?? data_get($state, "data.{$property}");
        $value = is_scalar($value) ? trim(strip_tags((string) $value)) : '';

        return $value === '' ? $label : $label.' · '.Str::limit($value, 60);
    }

    protected function blockLabel(Block $block): string
    {
        return $this->labelFor((string) $block->blockType(), BlockFormState::fromRecord($block));
    }

    protected function stateLabel(string $key): string
    {
        return $this->labelFor($this->itemType($key), $this->getRawState()[$key]['data'] ?? []);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function labelFor(string $type, array $state): string
    {
        $registry = app(BlockRegistry::class);
        $class = $registry->classFor($type);

        return $class === null ? $type : $this->itemLabel($class, $registry->metadataFor($class)->label ?? Str::headline($type), $state);
    }

    /**
     * The saved block of an item, also a deleted one that is being restored;
     * null for a new one. The keys come from the browser: only the blocks of
     * this record are ever found.
     */
    protected function blockFor(string $key): ?Block
    {
        $block = $this->existingBlocks()->get($key)
            ?? (str_starts_with($key, 'record-') ? $this->deletedBlocks()->get($key) : null);

        return $block?->blockType() === $this->itemType($key) ? $block : null;
    }

    protected function itemType(string $key): string
    {
        return (string) ($this->getRawState()[$key]['type'] ?? '');
    }

    protected function makeBlock(string $key): Block
    {
        return $this->blocksRelationship()->make(['type' => $this->itemType($key)]);
    }

    /**
     * @return Collection<string, Block>
     */
    protected function existingBlocks(): Collection
    {
        if (! $this->getRecord()?->exists) {
            return new Collection;
        }

        return $this->existingBlocks ??= $this->keyed($this->blocksRelationship());
    }

    /**
     * The latest first; none when the block model does not use soft deletes.
     *
     * @return Collection<string, Block>
     */
    protected function deletedBlocks(): Collection
    {
        if (! $this->getRecord()?->exists || ! $this->usesSoftDeletes()) {
            return new Collection;
        }

        return $this->deletedBlocks ??= $this->keyed($this->deletedBlocksQuery()->reorder('deleted_at', 'desc'));
    }

    /**
     * @return MorphMany<Block, Model>
     */
    protected function deletedBlocksQuery(): MorphMany
    {
        $query = $this->blocksRelationship();
        $query->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull('deleted_at');

        return $query;
    }

    /**
     * @param  MorphMany<Block, Model>  $query
     * @return Collection<string, Block>
     */
    protected function keyed(MorphMany $query): Collection
    {
        return $query
            ->withTranslations()
            ->with($this->relationsToLoad())
            ->get()
            ->toBase()
            ->mapWithKeys(fn (Block $block): array => ["record-{$block->getKey()}" => $block]);
    }

    /**
     * @return list<string>
     */
    protected function relationsToLoad(): array
    {
        return is_subclass_of(BlockModel::className(), HasMedia::class) ? ['media'] : [];
    }

    protected function forgetBlocks(): void
    {
        $this->existingBlocks = null;
        $this->deletedBlocks = null;
    }

    protected function usesSoftDeletes(): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive(BlockModel::className()), true);
    }

    protected function isDeleted(Block $block): bool
    {
        return method_exists($block, 'trashed') && $block->trashed();
    }

    /**
     * Changes with the contents of the block, not with its position.
     */
    protected function version(Block $block): string
    {
        return hash('xxh128', (string) json_encode([
            $block->blockType(),
            $block->getAttributes()['data'] ?? null,
            array_map($block->blockTranslationPayload(...), Locales::available()),
            $block instanceof HasMedia ? $block->getRelationValue('media')->pluck('uuid')->all() : [],
        ]));
    }

    /**
     * @return array<string, string|null>
     */
    protected function loadedVersions(): array
    {
        return (array) data_get($this->getLivewire(), $this->getStatePath().'_loaded', []);
    }

    /**
     * @param  array<string, string|null>  $versions
     */
    protected function setLoadedVersions(array $versions): void
    {
        $livewire = $this->getLivewire();

        data_set($livewire, $this->getStatePath().'_loaded', $versions);
    }

    /**
     * @return MorphMany<Block, Model>
     */
    protected function blocksRelationship(): MorphMany
    {
        $owner = $this->getModelInstance();

        if ($owner === null || ! method_exists($owner, 'blocks')) {
            throw new LogicException('BlocksBuilder needs a form whose model uses the HasBlocks trait.');
        }

        return $owner->blocks();
    }

    protected function isRegistered(Block $block): bool
    {
        return app(BlockRegistry::class)->classFor($block->blockType()) !== null;
    }
}
