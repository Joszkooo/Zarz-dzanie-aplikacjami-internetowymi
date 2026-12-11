<?php

namespace App;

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
        return once(fn() => Category::query()
            ->whereIsEnabled()
            ->where('parent_id', Category::query()->where('permalink_slug', self::RESTAURANTS_SLUG)->value('category_id') ?? 0)
            ->with('media')
            ->orderBy('priority')
            ->get()
            ->keyBy('category_id')
            ->toBase());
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
}
