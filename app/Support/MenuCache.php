<?php

namespace App\Support;

use Closure;
use DateTimeInterface;
use Igniter\Cart\Models\Mealtime;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;

/**
 * Cache menu food hallu (gotowy HTML, lista restauracji).
 *
 * Każda zmiana dania, kategorii, pory posiłku, promocji, składnika albo zdjęcia podbija numer wersji
 * (AppServiceProvider), więc od razu używane są nowe klucze, a stare wpisy same wygasają po TTL.
 * TTL obsługuje też to, co zależy od godziny: dostępność dań w porach posiłków i koniec promocji.
 */
class MenuCache
{
    public const TTL = 300;

    protected const VERSION_KEY = 'foodhall.menu.version';

    public static function version(): int
    {
        return (int)Cache::rememberForever(self::VERSION_KEY, fn() => 1);
    }

    public static function key(string $name, array $context = []): string
    {
        return 'foodhall.menu.v'.self::version().'.'.$name.'.'.md5(serialize([App::getLocale(), $context]));
    }

    public static function remember(string $name, array $context, Closure $callback): mixed
    {
        return Cache::remember(self::key($name, $context), self::TTL, $callback);
    }

    public static function flush(): void
    {
        Cache::forever(self::VERSION_KEY, self::version() + 1);
    }

    /**
     * Identyfikatory włączonych pór posiłków, które NIE są dostępne w podanym terminie odbioru
     * (tak samo jak Menu::isAvailable). Termin pochodzi z sesji klienta, więc ten odcisk jest częścią
     * klucza cache HTML menu: klienci z tą samą dostępnością dzielą jeden wpis.
     */
    public static function unavailableMealtimes(DateTimeInterface $dateTime): array
    {
        return self::remember('mealtimes', [], fn() => Mealtime::query()->get())
            ->filter(fn(Mealtime $mealtime) => $mealtime->isEnabled() && !$mealtime->isAvailable($dateTime))
            ->map(fn(Mealtime $mealtime) => (int)$mealtime->getKey())
            ->sort()
            ->values()
            ->all();
    }
}
