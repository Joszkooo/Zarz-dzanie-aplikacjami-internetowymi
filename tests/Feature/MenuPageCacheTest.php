<?php

namespace Tests\Feature;

use Igniter\Cart\Models\Menu;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MenuPageCacheTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // TastyIgniter czyści statyczne rozszerzenia modeli (m.in. źródło strony motywu) w callbacku terminating
        // po każdym żądaniu, bo zakłada jedno żądanie na aplikację. Drugie żądanie w tej samej aplikacji testowej
        // kończy się wtedy błędem 500 (Pagic Model::getSourceName() zwraca null). Cache typu array i transakcja
        // bazy żyją tylko w tej aplikacji, więc nie możemy jej odtworzyć między żądaniami; wyłączamy czyszczenie.
        $terminating = new \ReflectionProperty($this->app, 'terminatingCallbacks');
        $terminating->setValue($this->app, []);
    }

    public function test_menu_html_is_reused_between_requests(): void
    {
        $menu = Menu::query()->where('menu_status', 1)->firstOrFail();
        $this->get('/food-hall/menus')->assertOk()->assertSee($menu->menu_name);

        // Zmiana z pominięciem zdarzeń modelu: cache nie wie o niej, więc strona pokazuje stary HTML
        DB::table('menus')->where('menu_id', $menu->getKey())->update(['menu_name' => 'Zmiana bez zdarzeń']);

        $this->get('/food-hall/menus')->assertOk()->assertDontSee('Zmiana bez zdarzeń');
    }

    public function test_dish_change_in_panel_is_visible_immediately(): void
    {
        $this->get('/food-hall/menus')->assertOk();

        $menu = Menu::query()->where('menu_status', 1)->firstOrFail();
        $menu->menu_name = 'Danie po zmianie w panelu';
        $menu->save();

        $this->get('/food-hall/menus')->assertOk()->assertSee('Danie po zmianie w panelu');
    }
}
