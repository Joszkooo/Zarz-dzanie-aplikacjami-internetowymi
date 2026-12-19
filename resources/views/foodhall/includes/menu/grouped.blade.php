{{--
    Menu food hallu z cache. Gotowy HTML (karty restauracji i 80 dań) budujemy raz,
    a nie przy każdym wejściu. Renderowanie jest w grouped-content.blade.php, unieważnianie w App\Support\MenuCache.
    Dostępność dań w porach posiłków zależy od terminu odbioru wybranego przez klienta (sesja),
    dlatego odcisk niedostępnych pór (unavailableMealtimes) jest częścią klucza.
--}}
@php
    $__menuVars = \Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path']);
    $__menuHtml = \App\Support\MenuCache::remember('grouped', [
        'location' => \Igniter\Local\Facades\Location::current()?->getKey(),
        'orderType' => \Igniter\Local\Facades\Location::orderType(),
        'search' => $menuSearchTerm ?? '',
        'page' => method_exists($groupedMenuItems, 'currentPage') ? $groupedMenuItems->currentPage() : 1,
        'unavailableMealtimes' => \App\Support\MenuCache::unavailableMealtimes(\Igniter\Local\Facades\Location::orderDateTime()),
    ], fn() => view('igniter-orange::includes.menu.grouped-content', $__menuVars)->render());
@endphp
{!! $__menuHtml !!}
