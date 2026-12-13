<?php

use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Block;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Page;

beforeEach(function () {
    $this->page = Page::query()->create(['title' => 'Home']);
});

it('lists the blocks of the record with their type and title', function () {
    $hero = makeBlock($this->page, 'hero', ['title' => 'Benvenuti']);
    $spacer = makeBlock($this->page, 'spacer', ['size' => 2]);
    $other = makeBlock(Page::query()->create(['title' => 'Altra']), 'spacer', ['size' => 2]);

    blocksManager($this->page)
        ->assertCanSeeTableRecords([$hero, $spacer], inOrder: true)
        ->assertCanNotSeeTableRecords([$other])
        ->assertTableColumnFormattedStateSet('type', 'Hero', $hero)
        ->assertTableColumnStateSet('preview', 'Benvenuti', $hero)
        ->assertTableColumnStateSet('preview', null, $spacer);
});

it('reorders the blocks', function () {
    $first = makeBlock($this->page, 'spacer', ['size' => 1]);
    $second = makeBlock($this->page, 'spacer', ['size' => 2]);

    blocksManager($this->page)->call('reorderTable', [(string) $second->id, (string) $first->id]);

    expect(Block::query()->orderBy('sort_order')->pluck('id')->all())->toBe([$second->id, $first->id]);
});
