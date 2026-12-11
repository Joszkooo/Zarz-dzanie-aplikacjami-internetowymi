<?php

namespace App\Providers;

use Igniter\Local\Facades\Location;
use Igniter\Local\Models\Location as LocationModel;
use Igniter\Main\Classes\MainController;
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
        //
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
    }
}
