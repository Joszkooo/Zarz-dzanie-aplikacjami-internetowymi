<?php

namespace Tests\Feature;

use App\FoodHall;
use Igniter\Cart\Models\Menu;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Tests\TestCase;

class FoodHallTest extends TestCase
{
    use DatabaseTransactions;

    public function test_restaurants_come_from_cache_in_next_request(): void
    {
        $this->assertNotEmpty(FoodHall::restaurants());
        Once::flush(); // jak nowe żądanie

        DB::flushQueryLog();
        DB::enableQueryLog();
        FoodHall::restaurants();

        $this->assertCount(0, DB::getQueryLog());
    }

    public function test_cart_grouping_query_count_does_not_grow_with_items(): void
    {
        FoodHall::restaurants();
        $menus = Menu::query()->limit(3)->get();
        $this->assertCount(3, $menus);
        $item = fn(Menu $menu) => (object)['id' => $menu->getKey()];

        DB::flushQueryLog();
        DB::enableQueryLog();
        FoodHall::groupCartByRestaurant(collect([$item($menus[0])]));
        $one = count(DB::getQueryLog());

        DB::flushQueryLog();
        FoodHall::groupCartByRestaurant($menus->map($item));
        $three = count(DB::getQueryLog());

        $this->assertSame($one, $three);
    }

    public function test_cart_items_grouped_by_restaurant_name(): void
    {
        $menu = Menu::query()
            ->whereHas('categories', fn($query) => $query->whereIn('categories.category_id', FoodHall::restaurants()->keys()))
            ->firstOrFail();

        $groups = FoodHall::groupCartByRestaurant(collect([(object)['id' => $menu->getKey()]]));

        $this->assertSame([FoodHall::restaurantOf($menu)->name], $groups->keys()->all());
    }
}
