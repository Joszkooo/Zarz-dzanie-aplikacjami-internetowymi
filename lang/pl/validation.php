<?php

// Komunikaty błędów w formularzach klienta. Brakujące reguły wyświetlą się po angielsku.

return [
    'accepted' => 'Pole „:attribute” musi być zaakceptowane.',
    'between' => [
        'numeric' => 'Pole „:attribute” musi mieć wartość od :min do :max.',
        'string' => 'Pole „:attribute” musi mieć od :min do :max znaków.',
    ],
    'boolean' => 'Pole „:attribute” ma nieprawidłową wartość.',
    'confirmed' => 'Pole „:attribute” i jego powtórzenie nie są takie same.',
    'current_password' => 'Nieprawidłowe hasło.',
    'date' => 'Pole „:attribute” nie jest prawidłową datą.',
    'email' => 'Pole „:attribute” musi być prawidłowym adresem e-mail.',
    'exists' => 'Wybrana wartość pola „:attribute” jest nieprawidłowa.',
    'in' => 'Wybrana wartość pola „:attribute” jest nieprawidłowa.',
    'integer' => 'Pole „:attribute” musi być liczbą.',
    'max' => [
        'array' => 'Pole „:attribute” może mieć najwyżej :max pozycji.',
        'numeric' => 'Pole „:attribute” nie może być większe niż :max.',
        'string' => 'Pole „:attribute” może mieć najwyżej :max znaków.',
    ],
    'min' => [
        'array' => 'Pole „:attribute” musi mieć co najmniej :min pozycji.',
        'numeric' => 'Pole „:attribute” nie może być mniejsze niż :min.',
        'string' => 'Pole „:attribute” musi mieć co najmniej :min znaków.',
    ],
    'numeric' => 'Pole „:attribute” musi być liczbą.',
    'password' => [
        'letters' => 'Pole „:attribute” musi zawierać literę.',
        'mixed' => 'Pole „:attribute” musi zawierać małą i wielką literę.',
        'numbers' => 'Pole „:attribute” musi zawierać cyfrę.',
        'symbols' => 'Pole „:attribute” musi zawierać znak specjalny.',
        'uncompromised' => 'To hasło pojawiło się w wycieku danych. Wybierz inne.',
    ],
    'regex' => 'Pole „:attribute” ma nieprawidłowy format.',
    'required' => 'Pole „:attribute” jest wymagane.',
    'required_if' => 'Pole „:attribute” jest wymagane.',
    'required_with' => 'Pole „:attribute” jest wymagane.',
    'required_without' => 'Pole „:attribute” jest wymagane.',
    'same' => 'Pola „:attribute” i „:other” muszą być takie same.',
    'string' => 'Pole „:attribute” musi być tekstem.',
    'unique' => 'Ta wartość pola „:attribute” jest już zajęta.',

    // Nazwy pól, których TastyIgniter nie tłumaczy sam
    'attributes' => [
        'email' => 'Adres e-mail',
        'password' => 'Hasło',
        'telephone' => 'Telefon',
        'form.email' => 'Adres e-mail',
        'form.password' => 'Hasło',
    ],
];
