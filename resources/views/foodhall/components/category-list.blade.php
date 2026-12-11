{{-- Filtr po rodzaju dania. Wybór trzyma Alpine ($store.foodhall), więc filtrowanie działa bez przeładowania strony. --}}
@php
    $dishTypes = $categories->reject(fn($category) => \App\FoodHall::restaurants()->has($category->category_id))
        ->where('permalink_slug', '!=', \App\FoodHall::RESTAURANTS_SLUG)
        ->where('menus_count', '>', 0);
@endphp
<script>
    (function () {
        const register = () => Alpine.store('foodhall', {
            restaurant: null,
            type: null,
            pick(filter, id) {
                this[filter] = this[filter] === id ? null : id;
                setTimeout(() => document.getElementById('foodhall-menu')?.scrollIntoView({behavior: 'smooth'}), 50);
            },
            shows(restaurant, types) {
                return (!this.restaurant || this.restaurant === restaurant) && (!this.type || types.includes(this.type));
            },
        });

        window.Alpine ? register() : document.addEventListener('alpine:init', register, {once: true});
    })();
</script>
<div class="layout-scrollable w-100" x-data>
    <ul id="navbar-categories" class="nav nav-pills nav-inline flex-nowrap flex-md-wrap py-3 w-100">
        <li class="nav-item">
            <button
                type="button"
                class="nav-link rounded py-2 text-nowrap"
                :class="{'active': !$store.foodhall.type}"
                x-on:click="$store.foodhall.pick('type', null)"
            >Wszystkie dania</button>
        </li>

        @foreach ($dishTypes as $category)
            <li class="nav-item">
                <button
                    type="button"
                    class="nav-link rounded py-2 text-nowrap"
                    :class="{'active': $store.foodhall.type === {{ $category->category_id }}}"
                    x-on:click="$store.foodhall.pick('type', {{ $category->category_id }})"
                >{{ $category->name }}</button>
            </li>
        @endforeach
    </ul>
</div>

<style>
    #foodhall-menu { scroll-margin-top: 145px; }
    .restaurant-card.active { border-color: var(--bs-primary) !important; box-shadow: 0 0 0 2px var(--bs-primary) !important; }
    .restaurant-avatar { width: 56px; height: 56px; flex-shrink: 0; object-fit: cover; }

    /* Bez zdjęcia TastyIgniter pokazuje szary obrazek zastępczy, lepiej nie pokazywać nic */
    .panel-local > img[src^="data:image"], .modal-top:has(img[src^="data:image"]) { display: none; }

    /* Koszyk zostaje widoczny podczas przewijania menu */
    div:has(> div > #cart-box) {
        position: sticky;
        top: 145px;
        max-height: calc(100vh - 165px);
        overflow-y: auto;
    }
</style>
