<?php

namespace App;

use App\Support\MenuCache;
use Igniter\Cart\Models\Category;
use Igniter\Cart\Models\Menu;
use Illuminate\Support\Collection;

/**
 * Restauracja = kategoria, której rodzicem jest kategoria o adresie (slug) "restauracje".
 * Pozostałe kategorie (Appetizer, Salads...) to rodzaje dań, po których filtruje klient.
 */
class FoodHall
{
    public const RESTAURANTS_SLUG = 'restauracje';

    public static function restaurants(): Collection
    {
        // once(): raz na żądanie; MenuCache: między żądaniami, do zmiany kategorii w panelu
        return once(fn() => MenuCache::remember('restaurants', [], fn() => Category::query()
            ->whereIsEnabled()
            ->where('parent_id', Category::query()->where('permalink_slug', self::RESTAURANTS_SLUG)->value('category_id') ?? 0)
            ->with('media')
            ->orderBy('priority')
            ->get()
            ->keyBy('category_id')
            ->toBase()));
    }

    public static function restaurantOf(?Menu $menu): ?Category
    {
        return self::restaurants()->get(
            $menu?->categories->pluck('category_id')->first(fn($id) => self::restaurants()->has($id)),
        );
    }

    /**
     * Identyfikatory rodzajów dań przypisanych do produktu.
     */
    public static function typeIdsOf(Menu $menu): array
    {
        return $menu->categories->pluck('category_id')->diff(self::restaurants()->keys())->values()->all();
    }

    /**
     * Pozycje koszyka pogrupowane według nazwy restauracji ('' = danie bez restauracji).
     * Dania ładujemy jednym zapytaniem, bo $cartItem->model robi osobne find() przy każdym odczycie.
     */
    public static function groupCartByRestaurant(Collection $cartItems): Collection
    {
        $menus = Menu::query()
            ->with('categories')
            ->findMany($cartItems->pluck('id')->unique()->values()->all())
            ->keyBy(fn(Menu $menu) => $menu->getKey());

        return $cartItems->groupBy(fn($item) => self::restaurantOf($menus->get($item->id))?->name ?? '');
    }
}
