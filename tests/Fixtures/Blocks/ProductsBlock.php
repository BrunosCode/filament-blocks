<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks;

use BrunosCode\Blocks\Attributes\Block;
use BrunosCode\Blocks\Attributes\FromRelation;
use BrunosCode\Blocks\Attributes\Translatable;
use BrunosCode\Blocks\TranslatableBlockData;
use BrunosCode\FilamentBlocks\Attributes\Field;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Category;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Product;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Attributes\Validation\Present;

#[Block('products', label: 'Prodotti', icon: 'heroicon-o-beaker')]
class ProductsBlock extends TranslatableBlockData
{
    #[FromRelation(Category::class, key: 'category_id')]
    public ?Category $category = null;

    /** @var Collection<int, Product> */
    #[FromRelation(Product::class, key: 'product_ids')]
    public Collection $products;

    /**
     * @param  list<int>  $product_ids
     */
    public function __construct(
        #[Translatable]
        public ?string $title = null,
        public ?int $category_id = null,
        #[Present, Field(label: 'Prodotti', titleAttribute: 'admin_label')]
        public array $product_ids = [],
    ) {}

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return ['product_ids.*' => ['integer']];
    }
}
