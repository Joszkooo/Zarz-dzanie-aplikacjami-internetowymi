{{-- Skrypty strony (nadpisuje includes/scripts motywu Orange): bez mapy Leaflet, bo food hall ma tylko odbiór na miejscu --}}
{!! Assets::getJsVars() !!}
{!! preg_replace('#<script[^>]*leaflet[^>]*>\s*</script>\s*#i', '', \Igniter\System\Facades\Assets::getJs()) !!}
@stack('scripts')
{!! $theme->ga_tracking_code !!}
@if (!empty($theme->custom_js))
    <script type="text/javascript">{!! $theme->custom_js !!}</script>
@endif
