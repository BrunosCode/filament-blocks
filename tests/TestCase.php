<?php

namespace BrunosCode\FilamentBlocks\Tests;

use BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks\CustomSchemaBlock;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks\FaqBlock;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks\HeroBlock;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks\ProductsBlock;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks\RequiredTitleBlock;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks\SpacerBlock;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks\TableBlock;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Filament\AdminPanelProvider;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Block;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    protected $enablesPackageDiscoveries = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::query()->create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'secret']));
    }

    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [AdminPanelProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('app.locale', 'it');
        $app['config']->set('blocks.model', Block::class);
        $app['config']->set('blocks.translations.enabled', true);
        $app['config']->set('blocks.locales', ['it', 'en']);
        $app['config']->set('blocks.fallback_locale', 'it');
        $app['config']->set('blocks.discover', []);
        $app['config']->set('blocks.blocks', [
            HeroBlock::class,
            TableBlock::class,
            FaqBlock::class,
            ProductsBlock::class,
            SpacerBlock::class,
            CustomSchemaBlock::class,
            RequiredTitleBlock::class,
        ]);
        $app['config']->set('media-library.disk_name', 'public');
    }

    protected function defineDatabaseMigrations(): void
    {
        $stubs = [
            __DIR__.'/../vendor/brunoscode/laravel-blocks/database/migrations/create_blocks_table.php.stub',
            __DIR__.'/../vendor/brunoscode/laravel-blocks/database/migrations/create_block_translations_table.php.stub',
            __DIR__.'/../vendor/spatie/laravel-medialibrary/database/migrations/create_media_table.php.stub',
        ];

        foreach ($stubs as $stub) {
            (include $stub)->up();
        }

        Schema::table('blocks', fn (Blueprint $table) => $table->softDeletes());

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedSmallInteger('year');
            $table->timestamps();
        });
    }
}
