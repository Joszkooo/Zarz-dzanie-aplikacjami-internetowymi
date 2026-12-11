<?php

namespace Database\Seeders;

use App\FoodHall;
use Igniter\Cart\Models\Category;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\MenuOption;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Restauracje i dania z pliku database/seeders/data/menu.php.
 */
class MenuSeeder extends Seeder
{
    public function run(): void
    {
        $data = require __DIR__.'/data/menu.php';

        $this->clearMenu();

        $types = [];
        foreach ($data['types'] as $index => $name) {
            $types[$name] = $this->createCategory(['name' => $name, 'priority' => $index + 1]);
        }

        $options = [];
        foreach ($data['options'] as $name => [$displayType, $values]) {
            $options[$name] = $this->createOption($name, $displayType, $values);
        }

        $parentId = $this->createCategory([
            'name' => 'Restauracje',
            'permalink_slug' => FoodHall::RESTAURANTS_SLUG,
            'priority' => 100,
        ]);

        $menuPriority = 0;
        foreach ($data['restaurants'] as $index => $restaurant) {
            $restaurantId = $this->createCategory([
                'name' => $restaurant['name'],
                'description' => $restaurant['description'],
                'parent_id' => $parentId,
                'priority' => $index + 1,
            ]);

            foreach ($restaurant['menu'] as $row) {
                [$name, $description, $price, $itemTypes] = $row;
                $itemOptions = $row[4] ?? [];

                $menu = Menu::query()->create([
                    'menu_name' => $name,
                    'menu_description' => $description,
                    'menu_price' => $price,
                    'minimum_qty' => 1,
                    'menu_status' => 1,
                    'menu_priority' => ++$menuPriority,
                ]);

                $menu->categories()->attach([$restaurantId, ...array_map(fn($type) => $types[$type], $itemTypes)]);

                foreach ($itemOptions as $position => $optionName) {
                    $this->attachOption($menu, $options[$optionName], $position);
                }
            }
        }

        $this->command?->info(sprintf('Restauracje: %d, dania: %d', count($data['restaurants']), $menuPriority));
    }

    protected function clearMenu(): void
    {
        // Przez modele, żeby usunąć też zdjęcia
        Menu::query()->get()->each->delete();
        Category::query()->get()->each->delete();

        foreach ([
            'menu_categories', 'menu_mealtimes', 'menus_specials', 'menu_options', 'menu_option_values',
            'menu_item_options', 'menu_item_option_values', 'stocks', 'igniter_cart_cart',
        ] as $table) {
            DB::table($table)->delete();
        }
    }

    protected function createCategory(array $attributes): int
    {
        return Category::query()->create($attributes + ['status' => true])->category_id;
    }

    protected function createOption(string $name, string $displayType, array $values): MenuOption
    {
        $option = MenuOption::query()->create(['option_name' => $name, 'display_type' => $displayType]);

        $position = 0;
        foreach ($values as $value => $price) {
            $option->option_values()->create(['name' => $value, 'price' => $price, 'priority' => $position++]);
        }

        return $option;
    }

    protected function attachOption(Menu $menu, MenuOption $option, int $position): void
    {
        $isRadio = $option->display_type === 'radio';

        $menuOption = $menu->menu_options()->create([
            'option_id' => $option->option_id,
            'is_required' => $isRadio,
            'priority' => $position,
        ]);

        foreach ($option->option_values()->orderBy('priority')->get() as $index => $value) {
            $menuOption->menu_option_values()->create([
                'option_value_id' => $value->option_value_id,
                'priority' => $index,
                'is_default' => $isRadio && $index === 0,
            ]);
        }
    }
}
