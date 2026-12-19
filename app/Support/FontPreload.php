<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/**
 * Preload czcionek Inter, których potrzebuje polski tekst (podzbiory latin i latin-ext).
 *
 * Bez preloadu przeglądarka odkrywa plik czcionki dopiero po wczytaniu fonts.css, a zamiana
 * czcionki zastępczej na Inter przesuwa układ (CLS desktop 0,127, cel < 0,1). Wbudowany
 * preload paczki spatie wczytuje wszystkie 7 podzbiorów (+85 KB cyrylicy, greki i wietnamskiego,
 * których nie używamy), dlatego preloadujemy tylko potrzebne.
 */
class FontPreload
{
    public const SUBSETS = ['latin', 'latin-ext'];

    public static function links(): HtmlString
    {
        $url = config('google-fonts.fonts.default');
        // Folder musi być liczony tak samo jak w Spatie\GoogleFonts\GoogleFonts::path()
        $path = collect([config('google-fonts.path'), substr(md5($url), 0, 10), 'fonts.css'])
            ->filter()
            ->join('/');
        $disk = Storage::disk(config('google-fonts.disk'));

        // Czcionki jeszcze nie pobrane: @googlefonts pobierze je samo przy pierwszym żądaniu
        if (! $disk->exists($path)) {
            return new HtmlString('');
        }

        $urls = [];
        preg_match_all('#/\*\s*([\w-]+)\s*\*/\s*@font-face\s*\{[^}]*?src:\s*url\(([^)]+)\)#s', $disk->get($path), $matches, PREG_SET_ORDER);
        foreach ($matches as [, $subset, $fontUrl]) {
            if (in_array($subset, self::SUBSETS, true)) {
                $urls[$fontUrl] = true;
            }
        }

        return new HtmlString(collect(array_keys($urls))
            ->map(fn ($fontUrl) => '<link rel="preload" href="'.e($fontUrl).'" as="font" type="font/woff2" crossorigin>')
            ->join("\n"));
    }
}
