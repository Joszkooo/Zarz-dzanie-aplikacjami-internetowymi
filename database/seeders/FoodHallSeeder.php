<?php

namespace Database\Seeders;

use Igniter\Local\Models\Location;
use Igniter\Main\Models\Theme;
use Igniter\System\Models\Currency;
use Igniter\System\Models\Language;
use Igniter\System\Models\Settings;
use Igniter\User\Facades\AdminAuth;
use Igniter\User\Models\Customer;
use Igniter\User\Models\CustomerGroup;
use Igniter\User\Models\User;
use Igniter\User\Models\UserGroup;
use Igniter\User\Models\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Ustawienia food hallu: język, waluta, lokalizacja, płatność, teksty i konta testowe.
 */
class FoodHallSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedLanguage();
        $this->seedCurrency();
        $this->seedLocation();
        $this->seedPayment();
        $this->seedTexts();
        $this->seedAccounts();

        Cache::flush();
    }

    protected function seedLanguage(): void
    {
        Language::query()->updateOrCreate(['code' => 'pl'], ['name' => 'Polski', 'idiom' => 'polish', 'status' => true]);
        $this->setDefault('languages', ['code' => 'pl']);

        Settings::setPref('supported_languages', ['pl', 'en']);
        Settings::set([
            'site_name' => 'Food Hall',
            'sender_name' => 'Food Hall',
            // Bez tych adresów wysyłka potwierdzenia zamówienia kończy się błędem 500
            // (maile i tak trafiają tylko do logu, MAIL_MAILER=log).
            'site_email' => 'kontakt@foodhall.example',
            'sender_email' => 'kontakt@foodhall.example',
            'timezone' => 'Europe/Warsaw',
            'distance_unit' => 'km',
        ]);

        DB::table('countries')->where('iso_code_2', 'PL')->update([
            'country_name' => 'Polska',
            'format' => "{address_1}\r\n{address_2}\r\n{postcode} {city}\r\n{country}",
        ]);
        $this->setDefault('countries', ['iso_code_2' => 'PL']);
    }

    protected function seedCurrency(): void
    {
        Currency::query()->updateOrCreate(['currency_code' => 'PLN'], [
            'currency_name' => 'Złoty polski',
            'currency_symbol' => "\u{A0}zł", // twarda spacja, żeby cena nie łamała się między wierszami
            'currency_rate' => 1,
            'symbol_position' => 1, // symbol po kwocie
            'thousand_sign' => '',
            'decimal_sign' => ',',
            'decimal_position' => 2,
            'country_id' => $this->polandId(),
            'iso_alpha2' => 'PL',
            'iso_alpha3' => 'POL',
            'iso_numeric' => 985,
            'currency_status' => 1,
        ]);
        $this->setDefault('currencies', ['currency_code' => 'PLN']);
    }

    protected function seedLocation(): void
    {
        $locationId = Location::query()->firstOrFail()->location_id;

        DB::table('locations')->where('location_id', $locationId)->update([
            'location_name' => 'Food Hall',
            'permalink_slug' => 'food-hall',
            'description' => 'Wiele restauracji, jedno zamówienie.',
            'location_address_1' => 'ul. Smaczna 1',
            'location_city' => 'Warszawa',
            'location_state' => null,
            'location_postcode' => '00-001',
            'location_country_id' => $this->polandId(),
            'location_telephone' => '221234567',
            'location_lat' => 52.229676,
            'location_lng' => 21.012229,
            'location_status' => 1,
        ]);

        // Tylko odbiór na miejscu
        DB::table('location_settings')->updateOrInsert(
            ['location_id' => $locationId, 'item' => 'delivery'],
            ['data' => json_encode(['is_enabled' => 0])],
        );
    }

    protected function seedPayment(): void
    {
        DB::table('payments')->where('code', 'cod')->update([
            'name' => 'Płatność przy odbiorze',
            'description' => 'Zapłać gotówką lub kartą, gdy odbierasz zamówienie.',
            'status' => 1,
        ]);
        $this->setDefault('payments', ['code' => 'cod']);
    }

    protected function seedTexts(): void
    {
        $statuses = [
            1 => ['Przyjęte', 'Przyjęliśmy Twoje zamówienie.'],
            2 => ['Oczekujące', 'Twoje zamówienie czeka na realizację.'],
            3 => ['W przygotowaniu', 'Twoje zamówienie jest w kuchni.'],
            4 => ['Gotowe do odbioru', 'Twoje zamówienie czeka na odbiór.'],
            5 => ['Zrealizowane', 'Smacznego!'],
            6 => ['Potwierdzona', 'Twoja rezerwacja została potwierdzona.'],
            7 => ['Anulowana', 'Twoja rezerwacja została anulowana.'],
            8 => ['Oczekująca', 'Twoja rezerwacja czeka na potwierdzenie.'],
            9 => ['Anulowane', 'Twoje zamówienie zostało anulowane.'],
        ];
        foreach ($statuses as $id => [$name, $comment]) {
            DB::table('statuses')->where('status_id', $id)->update(['status_name' => $name, 'status_comment' => $comment]);
        }

        $pages = [
            'about-us' => ['O nas', '<p>Food Hall to wiele restauracji pod jednym dachem. Wybierz dania z różnych kuchni, złóż jedno zamówienie i odbierz wszystko w jednym miejscu.</p>'],
            'policy' => ['Polityka prywatności', '<p>Twoich danych używamy wyłącznie do realizacji zamówień.</p>'],
            'terms-and-conditions' => ['Regulamin', '<p>Zamówienia odbierasz na miejscu w Food Hallu. Płacisz przy odbiorze, gotówką lub kartą.</p>'],
        ];
        foreach ($pages as $slug => [$title, $content]) {
            DB::table('pages')->where('permalink_slug', $slug)->update(['title' => $title, 'content' => $content]);
        }

        foreach (['About Us' => 'O nas', 'Privacy Policy' => 'Polityka prywatności', 'Pages' => 'Strony'] as $english => $polish) {
            DB::table('igniter_pages_menu_items')->where('title', $english)->update(['title' => $polish]);
        }

        foreach (['Breakfast' => 'Śniadanie', 'Lunch' => 'Obiad', 'Dinner' => 'Kolacja'] as $english => $polish) {
            DB::table('mealtimes')->where('mealtime_name', $english)->update(['mealtime_name' => $polish]);
        }

        // getDefault() zwraca null, gdy wiersz motywu jest wyłączony (świeża instalacja: motyw działa z config 'defaultTheme'),
        // a dane motywu czyta się po kodzie niezależnie od statusu (Theme::forTheme), więc szukamy też po kodzie
        if ($theme = Theme::getDefault() ?? Theme::firstWhere('code', config('igniter-system.defaultTheme', 'igniter-orange'))) {
            $theme->data = array_merge($theme->data ?: [], [
                'gdpr_cookie_message' => 'Ta strona używa plików cookie, żeby działał koszyk i logowanie.',
                'gdpr_more_info_text' => 'Więcej informacji',
                'gdpr_more_info_link' => (string)DB::table('pages')->where('permalink_slug', 'policy')->value('page_id'),
                'gdpr_accept_text' => 'OK',
                // Ustawienie motywu (spójne z panelem); faktyczną listę czcionek bierze config/google-fonts.php, bo motyw stosuje font-url za późno
                'font-download' => true,
                'font-url' => 'https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap',
            ]);
            $theme->save();
        }

        DB::table('customer_groups')->where('group_name', 'Default group')->update(['group_name' => 'Klienci']);
        DB::table('dining_tables')->update(['name' => DB::raw("replace(name, 'Table ', 'Stolik ')")]);
    }

    /**
     * Konta testowe. Powstają tylko wtedy, gdy ich jeszcze nie ma.
     */
    protected function seedAccounts(): void
    {
        if (User::query()->doesntExist()) {
            AdminAuth::getProvider()->register([
                'name' => 'Admin',
                'email' => 'admin@example.com',
                'username' => 'admin',
                'password' => '123456',
                'super_user' => true,
                'user_role_id' => UserRole::query()->value('user_role_id'),
                'groups' => [UserGroup::query()->value('user_group_id')],
                'locations' => [Location::query()->value('location_id')],
            ], true);
        }

        // Panel admina nie ma polskiego tłumaczenia, więc zostaje w całości po angielsku
        DB::table('admin_users')->whereNull('language_id')->update([
            'language_id' => Language::query()->where('code', 'en')->value('language_id'),
        ]);

        if (Customer::query()->where('email', 'klient@example.com')->doesntExist()) {
            Customer::query()->create([
                'first_name' => 'Jan',
                'last_name' => 'Kowalski',
                'email' => 'klient@example.com',
                'password' => 'Klient123!',
                'telephone' => '500600700',
                'customer_group_id' => CustomerGroup::query()->value('customer_group_id'),
                'status' => true,
                'is_activated' => true,
            ]);
        }
    }

    protected function polandId(): int
    {
        return (int)DB::table('countries')->where('iso_code_2', 'PL')->value('country_id');
    }

    protected function setDefault(string $table, array $where): void
    {
        DB::table($table)->update(['is_default' => 0]);
        DB::table($table)->where($where)->update(['is_default' => 1]);
    }
}
