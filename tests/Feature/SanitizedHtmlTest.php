<?php

use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Block;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Page;
use Filament\Actions\Testing\TestAction;

const MALICIOUS_HTML = '<p onclick="steal()">Note <strong>fruttate</strong> <a href="javascript:steal()">clic</a></p><script>steal()</script>';

beforeEach(function () {
    $this->page = Page::query()->create(['title' => 'Home']);
});

it('sanitizes rich text written from code in every locale', function (string $locale) {
    $block = makeBlock($this->page, 'hero', ['title' => 'Titolo', 'description' => MALICIOUS_HTML], [
        'en' => ['title' => 'Title', 'description' => MALICIOUS_HTML],
    ]);

    expect($block->dataFor($locale)->description)
        ->toContain('<strong>fruttate</strong>')
        ->not->toContain('<script')
        ->not->toContain('onclick')
        ->not->toContain('javascript:');
})->with(['it', 'en']);

it('stores sanitized rich text from the form', function () {
    blocksManager($this->page)
        ->callAction(TestAction::make('create_hero')->table(), data: [
            'data' => ['variant' => 'default'],
            'translations' => [
                'it' => ['title' => 'Titolo', 'description' => '<p>Testo</p>'],
                'en' => ['title' => 'Title', 'description' => MALICIOUS_HTML],
            ],
        ])
        ->assertHasNoActionErrors();

    expect(Block::query()->sole()->blockTranslationPayload('en')['description'])
        ->toContain('<strong>fruttate</strong>')
        ->not->toContain('<script')
        ->not->toContain('onclick')
        ->not->toContain('javascript:');
});
