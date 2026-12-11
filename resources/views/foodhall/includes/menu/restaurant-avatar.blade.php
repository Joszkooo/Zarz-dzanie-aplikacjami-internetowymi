{{-- Zdjęcie restauracji, a gdy go brak: pierwsza litera nazwy --}}
@if ($restaurant->hasMedia('thumb'))
    <img
        class="restaurant-avatar rounded-circle"
        src="{{ $restaurant->getThumb(['width' => 112, 'height' => 112]) }}"
        alt=""
    />
@else
    <span class="restaurant-avatar rounded-circle bg-primary text-white fw-bold fs-4 d-flex align-items-center justify-content-center">{{ mb_substr($restaurant->name, 0, 1) }}</span>
@endif
