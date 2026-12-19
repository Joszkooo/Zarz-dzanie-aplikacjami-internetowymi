<?php

namespace Tests\Feature;

use App\Support\MenuCache;
use Igniter\Cart\Models\Mealtime;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\MenuItemOption;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MenuCacheTest extends TestCase
{
    use DatabaseTransactions;

    public function test_remember_runs_callback_once_until_flush(): void
    {
        $calls = 0;
        $callback = function() use (&$calls) {
            $calls++;

            return 'html';
        };

        $this->assertSame('html', MenuCache::remember('test', [], $callback));
        $this->assertSame('html', MenuCache::remember('test', [], $callback));
        $this->assertSame(1, $calls);

        MenuCache::flush();
        MenuCache::remember('test', [], $callback);
        $this->assertSame(2, $calls);
    }

    public function test_key_depends_on_context_and_locale(): void
    {
        $this->assertNotSame(MenuCache::key('test', ['page' => 1]), MenuCache::key('test', ['page' => 2]));

        $polish = MenuCache::key('test');
        app()->setLocale('en');
        $this->assertNotSame($polish, MenuCache::key('test'));
    }

    public function test_saving_a_dish_flushes_menu_cache(): void
    {
        $before = MenuCache::version();

        Menu::query()->firstOrFail()->touch();

        $this->assertSame($before + 1, MenuCache::version());
    }

    public function test_unavailable_mealtimes_depend_on_pickup_time(): void
    {
        $mealtime = Mealtime::query()->firstOrFail();
        $mealtime->mealtime_status = true;
        $mealtime->validity = 'period';
        $mealtime->start_at = now()->addDay();
        $mealtime->end_at = now()->addDays(2);
        $mealtime->save();

        $this->assertContains($mealtime->getKey(), MenuCache::unavailableMealtimes(now()));
        $this->assertNotContains($mealtime->getKey(), MenuCache::unavailableMealtimes(now()->addDay()->addHour()));
    }

    public function test_saving_a_dish_option_flushes_menu_cache(): void
    {
        $before = MenuCache::version();

        MenuItemOption::query()->firstOrFail()->touch();

        $this->assertSame($before + 1, MenuCache::version());
    }

    public function test_flush_waits_for_transaction_commit(): void
    {
        $before = MenuCache::version();

        DB::transaction(function() use ($before) {
            Menu::query()->firstOrFail()->touch();

            $this->assertSame($before, MenuCache::version());
        });

        $this->assertSame($before + 1, MenuCache::version());
    }
}
