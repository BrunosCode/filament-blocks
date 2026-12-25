<?php

namespace BrunosCode\FilamentBlocks\Forms\Components;

use BrunosCode\Blocks\BlockData;
use BrunosCode\Blocks\Models\Block;
use BrunosCode\Blocks\Support\BlockModel;
use BrunosCode\Blocks\Support\BlockRegistry;
use BrunosCode\Blocks\Support\Locales;
use BrunosCode\FilamentBlocks\Schema\BlockSchema;
use BrunosCode\FilamentBlocks\State\BlockFormState;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block as BuilderBlock;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * The blocks of a record inside its own form: added, edited, moved and deleted
 * in place, and saved together with the record. The model of the form uses the
 * HasBlocks trait.
 *
 * The state is the one of a Filament builder, keyed by `record-{id}` for the
 * saved blocks. Blocks whose type is not registered are not listed, and are
 * left as they are.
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
        $this->existingBlocks = null;
        $this->clearCachedChildSchemas();

        $this->state($this->existingBlocks()
            ->filter(fn (Block $block): bool => $this->isRegistered($block))
            ->map(fn (Block $block): array => [
                'type' => $block->blockType(),
                'data' => BlockFormState::fromRecord($block),
            ])
            ->all());
    }

    /**
     * Runs the rules of the block classes on every block before anything is
     * saved: a record must not be stored with only some of its blocks.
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
    }

    protected function saveBlocks(): void
    {
        $this->existingBlocks = null;
        $items = $this->getItems();

        $untouched = $this->existingBlocks()->reject(fn (Block $block): bool => $this->isRegistered($block));
        $kept = array_filter(array_map(fn (int|string $key): ?Block => $this->blockFor((string) $key), array_keys($items)));

        $this->existingBlocks()
            ->diffKeys($untouched)
            ->reject(fn (Block $block): bool => in_array($block, $kept, true))
            ->each(fn (Block $block) => $block->delete());

        $usedPositions = $untouched->map(fn (Block $block): int => $block->sort_order)->all();
        $position = 0;

        foreach ($items as $key => $item) {
            do {
                $position++;
            } while (in_array($position, $usedPositions, true));

            $existing = $this->blockFor((string) $key);
            $block = $existing ?? $this->makeBlock((string) $key);

            BlockFormState::apply($block, $item->getState(shouldCallHooksBefore: false), (string) $item->getStatePath());
            $block->setAttribute('sort_order', $position);
            $block->save();

            // The files of the blocks that already existed were saved before this method.
            if ($existing === null) {
                $item->model($block)->saveRelationships();
            }
        }

        $this->getRecord()?->unsetRelation('blocks');
    }

    /**
     * Puts a copy right after the block. Its files stay on the original.
     */
    protected function duplicateItem(string $key): void
    {
        $items = $this->getRawState() ?? [];

        if (! array_key_exists($key, $items)) {
            return;
        }

        $copy = $items[$key];
        unset($copy['data']['media']);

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

    /**
     * The saved block of an item; null for a new one. The keys come from the
     * browser: only the blocks of this record are ever found.
     */
    protected function blockFor(string $key): ?Block
    {
        $block = $this->existingBlocks()->get($key);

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

        return $this->existingBlocks ??= $this->blocksRelationship()
            ->withTranslations()
            ->get()
            ->toBase()
            ->mapWithKeys(fn (Block $block): array => ["record-{$block->getKey()}" => $block]);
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
