// Test obciążeniowy Food Hall (k6).
//
// Każda iteracja to nowy klient (czyste ciasteczka), który robi jedno z trzech:
//   70% ogląda menu, 20% dodaje dania do koszyka, 10% składa zamówienie.
// Między krokami klient "myśli" kilka sekund, jak człowiek.
//
// Uruchomienie: zobacz loadtest/README.md
//   TEST=smoke|ramp|lunch|soak   profil obciążenia (domyślnie smoke)
//   BASE_URL=http://192.168.1.16:8000
//   VUS=40                       liczba klientów w teście soak
//   PEAK=100                     szczyt w teście lunch

import http from 'k6/http';
import { check, sleep } from 'k6';
import { Counter } from 'k6/metrics';

const BASE = (__ENV.BASE_URL || 'http://localhost:8000').replace(/\/$/, '');
const TEST = __ENV.TEST || 'smoke';
const MENU = '/food-hall/menus';

const profiles = {
    // Szybkie sprawdzenie, czy skrypt i serwer działają.
    smoke: { executor: 'constant-vus', vus: 2, duration: '1m' },

    // Coraz więcej klientów, schodkami. Szukamy momentu, w którym system przestaje dawać radę.
    ramp: {
        executor: 'ramping-vus',
        startVUs: 0,
        stages: [
            { duration: '1m', target: 10 }, { duration: '2m', target: 10 },
            { duration: '1m', target: 25 }, { duration: '2m', target: 25 },
            { duration: '1m', target: 50 }, { duration: '2m', target: 50 },
            { duration: '1m', target: 100 }, { duration: '2m', target: 100 },
            { duration: '1m', target: 200 }, { duration: '2m', target: 200 },
            { duration: '1m', target: 0 },
        ],
        gracefulRampDown: '30s',
    },

    // Pora lunchu: spokojnie, nagły tłum, znowu spokojnie. Czy system wraca do normy?
    lunch: {
        executor: 'ramping-vus',
        startVUs: 0,
        stages: [
            { duration: '1m', target: 10 }, { duration: '2m', target: 10 },
            { duration: '20s', target: Number(__ENV.PEAK || 100) }, { duration: '3m', target: Number(__ENV.PEAK || 100) },
            { duration: '20s', target: 10 }, { duration: '3m', target: 10 },
            { duration: '20s', target: 0 },
        ],
        gracefulRampDown: '30s',
    },

    // Długo i równo: przegrzewanie Pi, wycieki pamięci, rosnące pliki sesji.
    soak: { executor: 'constant-vus', vus: Number(__ENV.VUS || 40), duration: __ENV.DURATION || '30m' },
};

export const options = {
    scenarios: { [TEST]: profiles[TEST] },
    // Granica "jeszcze działa": 95% odpowiedzi poniżej 3 s i mniej niż 1% błędów.
    // Test nie przerywa się po przekroczeniu, bo chcemy zobaczyć, co dzieje się dalej.
    thresholds: {
        http_req_duration: ['p(95)<3000'],
        http_req_failed: ['rate<0.01'],
        orders_failed: ['count<1'],
    },
    summaryTrendStats: ['avg', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
};

const ordersOk = new Counter('orders_ok');
const ordersFailed = new Counter('orders_failed');
const cartAdds = new Counter('cart_adds');

const think = (min, max) => sleep(min + Math.random() * (max - min));

const decode = (s) => s
    .replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');

// Adresy w HTML są pełne (APP_URL); bierzemy samą ścieżkę, żeby działało pod każdym adresem.
const pathOf = (url) => url.replace(/^https?:\/\/[^/]+/, '');

function page(path, name) {
    const res = http.get(BASE + path, { tags: { name } });
    check(res, { [`${name}: 200`]: (r) => r.status === 200 });
    return res;
}

// Przeglądarka przy pierwszej wizycie pobiera też CSS i JS. Te pliki generuje PHP, więc liczą się do obciążenia.
function assets(html) {
    const urls = [...html.matchAll(/(?:src|href)="([^"]*\/(?:_assets|livewire)\/[^"]+)"/g)].map((m) => pathOf(decode(m[1])));
    if (urls.length) {
        http.batch(urls.map((u) => ['GET', BASE + u, null, { tags: { name: 'assets' } }]));
    }
}

function snapshotOf(html, component) {
    for (const m of html.matchAll(/wire:snapshot="([^"]+)"/g)) {
        const snapshot = decode(m[1]);
        if (snapshot.includes(`"name":"${component}"`)) return snapshot;
    }
    return null;
}

function csrfOf(html) {
    const m = html.match(/data-csrf="([^"]+)"/);
    return m ? m[1] : null;
}

// Jedno wywołanie Livewire, tak jak robi to przeglądarka po kliknięciu.
function livewire(state, name, updates, method, params) {
    const res = http.post(`${BASE}/livewire/update`, JSON.stringify({
        _token: state.csrf,
        components: [{ snapshot: state.snapshot, updates, calls: [{ path: '', method, params }] }],
    }), {
        headers: { 'Content-Type': 'application/json', 'X-Livewire': 'true' },
        tags: { name },
    });

    let component = null;
    try {
        component = res.json('components.0');
    } catch (e) {
        // np. strona błędu 500 zamiast JSON-a
    }
    const ok = check(res, { [`${name}: 200`]: (r) => r.status === 200 && component !== null });
    if (!ok && __ENV.DEBUG) console.log(name, res.status, String(res.body).slice(0, 300));
    if (component) state.snapshot = component.snapshot;

    return component;
}

function openMenu() {
    const res = page(MENU, 'menu');
    assets(res.body || '');
    return res;
}

function addToCart(menuRes) {
    const html = menuRes.body || '';
    const state = { csrf: csrfOf(html), snapshot: snapshotOf(html, 'igniter-orange::cart-box') };
    // Dania bez wymaganych opcji mają przycisk, który od razu dodaje do koszyka.
    const ids = [...html.matchAll(/cart-box:add-item', \{menuId: (\d+)/g)].map((m) => Number(m[1]));
    if (!state.csrf || !state.snapshot || !ids.length) {
        check(null, { 'menu: jest koszyk i dania': () => false });
        return null;
    }

    // Klient wybiera 1-3 dania, zwykle z różnych restauracji.
    const count = 1 + Math.floor(Math.random() * 3);
    for (let i = 0; i < count; i++) {
        think(2, 6);
        const menuId = ids[Math.floor(Math.random() * ids.length)];
        if (livewire(state, 'add_to_cart', {}, '__dispatch', ['cart-box:add-item', { menuId, quantity: 1 }])) {
            cartAdds.add(1);
        }
    }

    return state;
}

function placeOrder(cartState) {
    think(2, 5);
    const goCheckout = livewire(cartState, 'go_to_checkout', {}, 'onProceedToCheckout', [1]);
    const redirect = goCheckout && goCheckout.effects && goCheckout.effects.redirect;
    if (!redirect) {
        ordersFailed.add(1);
        return;
    }

    const checkout = page(pathOf(redirect), 'checkout');
    const html = checkout.body || '';
    const state = { csrf: csrfOf(html), snapshot: snapshotOf(html, 'igniter-orange::checkout') };
    if (!state.snapshot) {
        ordersFailed.add(1);
        return;
    }

    think(8, 15); // wypełnianie formularza
    const confirm = livewire(state, 'confirm_order', {
        'fields.first_name': 'Klient',
        'fields.last_name': `Testowy ${__VU}`,
        'fields.email': `k6-${__VU}-${__ITER}@example.com`,
        'fields.telephone': '+48500600700',
        'fields.termsAgreed': true,
    }, '__dispatch', ['checkout::confirm', {}]);

    const done = confirm && confirm.effects && confirm.effects.redirect;
    if (check(done, { 'zamówienie złożone': (d) => Boolean(d) && d.includes('success') })) {
        ordersOk.add(1);
        page(pathOf(done), 'order_success');
    } else {
        ordersFailed.add(1);
    }
}

export default function () {
    // k6 czyści ciasteczka przed każdą iteracją, więc każda iteracja to nowy klient z nową sesją.
    // ONLY=order wymusza ścieżkę z zamówieniem (do sprawdzania skryptu).
    const roll = { order: 0.95, cart: 0.8, browse: 0 }[__ENV.ONLY] ?? Math.random();
    const menu = openMenu();
    if (menu.status !== 200) {
        think(1, 3);
        return;
    }

    if (roll < 0.7) {
        think(5, 15); // ogląda menu, filtruje (filtry działają w przeglądarce)
        if (Math.random() < 0.3) page(MENU, 'menu'); // czasem odświeża
        think(3, 8);
        return;
    }

    const cart = addToCart(menu);
    if (cart && roll >= 0.9) {
        placeOrder(cart);
    }
    think(3, 8);
}
