{{-- Menu food hallu: karty restauracji, a pod nimi dania pogrupowane według restauracji --}}
@php
    // Orange grupuje po kategoriach, więc danie może się powtarzać. Tu każde ma być raz, pod swoją restauracją.
    $menuItems = collect(method_exists($groupedMenuItems, 'items') ? $groupedMenuItems->items() : $groupedMenuItems)
        ->flatten(1)
        ->unique('id')
        ->sortBy(fn($item) => $item->model->menu_priority);
    $menuByRestaurant = $menuItems->groupBy(fn($item) => \App\FoodHall::restaurantOf($item->model)?->category_id ?? 0);
    $restaurants = \App\FoodHall::restaurants()->filter(fn($restaurant, $id) => $menuByRestaurant->has($id));
    $sectionTypes = $menuByRestaurant->map(fn($items) => $items->flatMap(fn($item) => \App\FoodHall::typeIdsOf($item->model))->unique()->values());
@endphp

<div x-data>
    @if ($restaurants->isNotEmpty())
        <h2 class="h4 fw-bold mb-3">Restauracje</h2>
        <div class="row g-3 mb-4">
            @foreach ($restaurants as $restaurant)
                <div class="col-12 col-sm-6" wire:key="restaurant-{{ $restaurant->category_id }}">
                    <div
                        role="button"
                        tabindex="0"
                        class="restaurant-card d-flex align-items-center bg-white border rounded shadow-sm p-3 h-100"
                        :class="{'active': $store.foodhall.restaurant === {{ $restaurant->category_id }}}"
                        x-on:click="$store.foodhall.pick('restaurant', {{ $restaurant->category_id }})"
                        x-on:keydown.enter="$store.foodhall.pick('restaurant', {{ $restaurant->category_id }})"
                    >
                        @include('igniter-orange::includes.menu.restaurant-avatar')
                        <div class="ms-3">
                            <div class="fw-bold">{{ $restaurant->name }}</div>
                            <div class="text-muted small">{{ $restaurant->description }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <div id="foodhall-menu">
        <button
            type="button"
            class="btn btn-outline-secondary btn-sm mb-3"
            x-cloak
            x-show="$store.foodhall.restaurant || $store.foodhall.type"
            x-on:click="$store.foodhall.restaurant = null; $store.foodhall.type = null"
        ><i class="fa fa-times me-1"></i>Pokaż wszystko</button>

        @forelse ($restaurants->keys()->push(0)->filter(fn($id) => $menuByRestaurant->has($id)) as $restaurantId)
            <div
                class="menu-group-item mb-5"
                wire:key="restaurant-menu-{{ $restaurantId }}"
                x-show="$store.foodhall.shows({{ $restaurantId }}, {{ $sectionTypes[$restaurantId]->toJson() }})"
            >
                @if ($restaurant = $restaurants->get($restaurantId))
                    <div class="d-flex align-items-center border-bottom pb-3 mb-3">
                        @include('igniter-orange::includes.menu.restaurant-avatar')
                        <div class="ms-3">
                            <h3 class="fw-bold mb-0">{{ $restaurant->name }}</h3>
                            <div class="text-muted">{{ $restaurant->description }}</div>
                        </div>
                    </div>
                @endif

                @include('igniter-orange::includes.menu.items', ['menuItems' => $menuByRestaurant[$restaurantId]])
            </div>
        @empty
            <p>@lang('igniter.local::default.text_empty_menus')</p>
        @endforelse

        <p
            class="text-muted"
            x-cloak
            x-show="!{{ $sectionTypes->map(fn($types, $id) => [$id, $types])->values()->toJson() }}.some(([id, types]) => $store.foodhall.shows(id, types))"
        >Ta restauracja nie ma dań tego rodzaju.</p>
    </div>
</div>
