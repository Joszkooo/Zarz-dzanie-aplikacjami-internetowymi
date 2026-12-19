{{--
    <head> strony (nadpisuje includes/head motywu Orange). Zmiany względem oryginału:
    - viewport bez blokady powiększania (dostępność),
    - opis strony, gdy strona nie ma własnego (SEO),
    - czcionka Inter z naszego serwera, gdy włączone jest pobieranie (motyw sprawdza $theme->font['download'],
      a ustawienie nazywa się 'font-download', więc w oryginale pobieranie nigdy nie działa),
    - preload tylko podzbiorów latin i latin-ext czcionki Inter (mniejszy CLS przy podmianie czcionki),
    - Font Awesome z naszego serwera zamiast cdnjs,
    - bez mapy Leaflet: food hall ma tylko odbiór na miejscu, mapa adresu dostawy jest zbędna,
    - kontrast tekstu co najmniej 4,5:1 i stały rozmiar logo (bez przesuwania układu).
--}}
{!! str_replace(', maximum-scale=1, user-scalable=no', '', get_metas()) !!}
<meta name="csrf-token" content="{{ csrf_token() }}">
@if ($favicon = $theme->favicon)
    <link href="{{ media_url($favicon) }}" rel="shortcut icon" type="image/ico">
@elseif ($site_logo !== 'no_photo.png')
    <link href="{{ media_thumb($site_logo, ['width' => 64, 'height' => 64]) }}" rel="shortcut icon" type="image/ico">
@else
    {!! get_favicon() !!}
@endif
<title>{{ lang(get_title() ?? '').lang('igniter.orange::default.title_separator').setting('site_name') }}</title>
<meta name="description" content="{{ $page->description ?: 'Food Hall: dania z 10 restauracji w jednym koszyku, odbiór na miejscu.' }}">
@if ($page->keywords)
    <meta name="keywords" content="{{ $page->keywords }}">
@endif
@if ($theme->{'font-download'})
    {!! \App\Support\FontPreload::links() !!}
    @googlefonts
@else
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="{{ $theme->{'font-url'} ?: 'https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap' }}" rel="stylesheet">
@endif
<link rel="preload" href="{{ asset('fonts/fontawesome/webfonts/fa-solid-900.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('fonts/fontawesome/css/all.min.css') }}">
{!! preg_replace('#<link[^>]*leaflet[^>]*>\s*#i', '', \Igniter\System\Facades\Assets::getCss()) !!}
@stack('styles')
<style>
    /* Kontrast co najmniej 4,5:1 (WCAG AA): kolory Bootstrapa 5.3 zamiast jaśniejszych z motywu */
    .text-muted { color: #6c757d !important; }
    .text-success { color: #198754 !important; }
    /* Logo ma stałe wymiary, więc nie przesuwa układu po wczytaniu */
    .navbar-brand .img-logo { width: var(--logo-height, 40px); height: var(--logo-height, 40px); object-fit: contain; }
</style>
@if (!empty($theme->custom_css))
    <style>{{$theme->custom_css}}</style>
@endif
