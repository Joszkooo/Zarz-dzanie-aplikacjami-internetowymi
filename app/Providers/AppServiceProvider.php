<?php

namespace App\Providers;

use App\Support\MenuCache;
use App\Support\RequestProfiler;
use Igniter\Cart\Models\Category;
use Igniter\Cart\Models\Ingredient;
use Igniter\Cart\Models\Mealtime;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\MenuItemOption;
use Igniter\Cart\Models\MenuSpecial;
use Igniter\Flame\Database\Attach\Media;
use Igniter\Local\Facades\Location;
use Igniter\Local\Models\Location as LocationModel;
use Igniter\Main\Classes\MainController;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Profiler liczy zapytania od początku żądania (także te z uruchamiania TastyIgniter).
        // Samo liczenie jest tanie, nagłówek pojawia się tylko przy PERF_TIMING=true.
        $this->app->singleton(RequestProfiler::class);
        $this->app['events']->listen(QueryExecuted::class, function(QueryExecuted $query) {
            $this->app->make(RequestProfiler::class)->record($query);
        });
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // Widoki z resources/views/foodhall zastępują widoki motywu Orange
        $this->app->booted(function() {
            View::prependNamespace('igniter-orange', resource_path('views/foodhall'));
        });

        // W food hallu jest tylko odbiór na miejscu, a TastyIgniter domyślnie zakłada dostawę
        Event::listen('location.current.updated', function() {
            Location::updateOrderType(LocationModel::COLLECTION);
        });

        // Wejście na stronę prowadzi od razu do menu wszystkich stoisk
        MainController::extend(function($controller) {
            $controller->bindEvent('page.init', function($page) {
                if ($page->permalink === '/') {
                    return redirect(restaurant_url('local.menus'));
                }
            });
        });

        // Zmiana w panelu (danie, opcje dania, kategoria, pora posiłku, promocja, składnik, zdjęcie) od razu unieważnia cache menu.
        // Flush dopiero po zatwierdzeniu transakcji (panel zapisuje w DB::transaction): inaczej równoległe żądanie
        // mogłoby odczytać stare dane i zapisać je w cache pod nową wersją na 5 minut.
        foreach ([Menu::class, MenuItemOption::class, Category::class, Mealtime::class, MenuSpecial::class, Ingredient::class, Media::class] as $model) {
            $model::saved(fn() => DB::afterCommit(fn() => MenuCache::flush()));
            $model::deleted(fn() => DB::afterCommit(fn() => MenuCache::flush()));
        }
    }
}
