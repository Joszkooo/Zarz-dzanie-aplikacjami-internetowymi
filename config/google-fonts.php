<?php

/*
 * Nadpisuje tylko listę czcionek z spatie/laravel-google-fonts (resztę ustawień paczki zostawiamy domyślną).
 *
 * Motyw Orange próbuje ustawić tę listę z ustawienia 'font-url', ale robi to już po utworzeniu obiektu
 * GoogleFonts, więc nie ma to żadnego skutku (zawsze działa domyślna Inter 400/700 z kursywą).
 * Dlatego adres jest tu, taki sam jak 'font-url' w FoodHallSeeder: Inter w 5 używanych grubościach.
 */
return [
    'fonts' => [
        'default' => 'https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap',
    ],
];
