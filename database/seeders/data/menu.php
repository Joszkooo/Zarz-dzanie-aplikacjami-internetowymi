<?php

/*
 * Dane do seedera: rodzaje dań, dodatki i restauracje z menu.
 *
 * Danie: [nazwa, opis, cena w zł, [rodzaje], [dodatki]] - dodatki można pominąć.
 */

$porcja = 'Wielkość porcji';
$pizza = 'Rozmiar pizzy';
$kawa = 'Rozmiar kawy';
$mleko = 'Mleko';
$sos = 'Sos';
$okrasa = 'Okrasa';
$burger = 'Dodatki do burgera';
$naPizze = 'Dodatki do pizzy';
$deser = 'Dodatki do deseru';

return [
    'types' => [
        'Śniadania',
        'Przystawki',
        'Zupy',
        'Sałatki',
        'Dania główne',
        'Pizza i makarony',
        'Burgery i kebaby',
        'Sushi',
        'Wegetariańskie',
        'Desery',
        'Kawa i herbata',
        'Napoje',
    ],

    // nazwa => [radio (jedna opcja, wymagana) albo checkbox (dowolnie wiele), [wartość => dopłata w zł]]
    'options' => [
        $porcja => ['radio', ['Standardowa' => 0, 'Duża' => 8]],
        $pizza => ['radio', ['Mała 28 cm' => 0, 'Duża 40 cm' => 14]],
        $kawa => ['radio', ['Mała' => 0, 'Duża' => 4]],
        $mleko => ['radio', ['Krowie' => 0, 'Bez laktozy' => 0, 'Owsiane' => 2.5]],
        $sos => ['radio', ['Łagodny' => 0, 'Mieszany' => 0, 'Ostry' => 0]],
        $okrasa => ['checkbox', ['Skwarki' => 4, 'Cebulka' => 2, 'Śmietana' => 2.5]],
        $burger => ['checkbox', ['Bekon' => 5, 'Dodatkowy ser' => 4, 'Jalapeño' => 3, 'Frytki' => 9]],
        $naPizze => ['checkbox', ['Podwójna mozzarella' => 6, 'Szynka' => 5, 'Pieczarki' => 4, 'Oliwki' => 4]],
        $deser => ['checkbox', ['Bita śmietana' => 3, 'Polewa czekoladowa' => 3, 'Świeże owoce' => 5]],
    ],

    'restaurants' => [
        [
            'name' => 'Pierogarnia u Zosi',
            'description' => 'Domowa kuchnia polska i ręcznie lepione pierogi',
            'menu' => [
                ['Żurek z białą kiełbasą', 'Na domowym zakwasie, z jajkiem i majerankiem', 18, ['Zupy']],
                ['Rosół z makaronem', 'Długo gotowany rosół z kury z domowym makaronem', 14, ['Zupy']],
                ['Pierogi ruskie', '8 sztuk z twarogiem, ziemniakami i cebulką', 26, ['Dania główne', 'Wegetariańskie'], [$okrasa]],
                ['Pierogi z mięsem', '8 sztuk z wołowiną i wieprzowiną', 29, ['Dania główne'], [$okrasa]],
                ['Pierogi z kapustą i grzybami', '8 sztuk z kiszoną kapustą i leśnymi grzybami', 28, ['Dania główne', 'Wegetariańskie'], [$okrasa]],
                ['Kotlet schabowy', 'Z ziemniakami i zasmażaną kapustą', 36, ['Dania główne']],
                ['Placki ziemniaczane', '5 placków z kwaśną śmietaną', 24, ['Dania główne', 'Wegetariańskie']],
                ['Kompot z truskawek', 'Domowy, 400 ml', 8, ['Napoje']],
            ],
        ],
        [
            'name' => 'Burgerownia Byk',
            'description' => 'Soczyste burgery ze 100% polskiej wołowiny',
            'menu' => [
                ['Klasyk', 'Wołowina 180 g, sałata, pomidor, cebula i sos burgerowy', 32, ['Burgery i kebaby'], [$burger]],
                ['Cheeseburger', 'Wołowina 180 g, podwójny cheddar i ogórek konserwowy', 35, ['Burgery i kebaby'], [$burger]],
                ['Byk BBQ', 'Wołowina 180 g, bekon, prażona cebulka i sos BBQ', 39, ['Burgery i kebaby'], [$burger]],
                ['Ostry Byk', 'Wołowina 180 g, jalapeño, cheddar i sos sriracha', 38, ['Burgery i kebaby'], [$burger]],
                ['Burger z kurczakiem', 'Chrupiący kurczak, colesław i majonez', 33, ['Burgery i kebaby'], [$burger]],
                ['Burger z halloumi', 'Grillowane halloumi, rukola i sos miętowy', 34, ['Burgery i kebaby', 'Wegetariańskie'], [$burger]],
                ['Frytki belgijskie', 'Grubo krojone, z majonezem czosnkowym', 14, ['Przystawki', 'Wegetariańskie']],
                ['Krążki cebulowe', '8 sztuk z sosem BBQ', 16, ['Przystawki', 'Wegetariańskie']],
            ],
        ],
        [
            'name' => 'Pizzeria Wezuwiusz',
            'description' => 'Neapolitańska pizza z pieca opalanego drewnem',
            'menu' => [
                ['Bruschetta', '3 grzanki z pomidorami, czosnkiem i bazylią', 18, ['Przystawki', 'Wegetariańskie']],
                ['Margherita', 'Sos pomidorowy, mozzarella i bazylia', 29, ['Pizza i makarony', 'Wegetariańskie'], [$pizza, $naPizze]],
                ['Capricciosa', 'Sos pomidorowy, mozzarella, szynka i pieczarki', 35, ['Pizza i makarony'], [$pizza, $naPizze]],
                ['Diavola', 'Sos pomidorowy, mozzarella i pikantne salami', 37, ['Pizza i makarony'], [$pizza, $naPizze]],
                ['Cztery sery', 'Mozzarella, gorgonzola, ricotta i ser kozi', 39, ['Pizza i makarony', 'Wegetariańskie'], [$pizza, $naPizze]],
                ['Spaghetti carbonara', 'Guanciale, żółtko, pecorino i czarny pieprz', 36, ['Pizza i makarony']],
                ['Lasagne bolognese', 'Zapiekana z ragù wołowym i beszamelem', 38, ['Pizza i makarony']],
                ['Tiramisu', 'Biszkopty nasączone espresso i krem mascarpone', 21, ['Desery']],
            ],
        ],
        [
            'name' => 'Sushi Fala',
            'description' => 'Świeże sushi i japońskie przekąski',
            'menu' => [
                ['Zupa miso', 'Z tofu, wakame i szczypiorkiem', 15, ['Zupy']],
                ['Edamame', 'Gotowana soja z solą morską', 17, ['Przystawki', 'Wegetariańskie']],
                ['Pierożki gyoza', '6 smażonych pierożków z kurczakiem', 25, ['Przystawki']],
                ['Futomaki z łososiem', '6 sztuk z łososiem, awokado i ogórkiem', 34, ['Sushi']],
                ['Uramaki z krewetką', '8 sztuk z krewetką w tempurze i sezamem', 42, ['Sushi']],
                ['Nigiri mix', '6 sztuk: łosoś, tuńczyk i krewetka', 44, ['Sushi']],
                ['Hosomaki z ogórkiem', '8 małych rolek z ogórkiem i sezamem', 19, ['Sushi', 'Wegetariańskie']],
                ['Zestaw Fala', '24 sztuki: futomaki, uramaki i hosomaki', 89, ['Sushi']],
            ],
        ],
        [
            'name' => 'Złoty Kebab',
            'description' => 'Kebab z rożna i smaki Bliskiego Wschodu',
            'menu' => [
                ['Kebab w bułce', 'Mięso z rożna, świeże warzywa i sos', 25, ['Burgery i kebaby'], [$porcja, $sos]],
                ['Kebab w tortilli', 'Mięso z rożna, warzywa i sos w cienkim placku', 27, ['Burgery i kebaby'], [$porcja, $sos]],
                ['Kebab na talerzu', 'Mięso z rożna, frytki, surówki i sos', 34, ['Dania główne', 'Burgery i kebaby'], [$porcja, $sos]],
                ['Falafel w tortilli', 'Kotleciki z ciecierzycy, warzywa i sos', 25, ['Burgery i kebaby', 'Wegetariańskie'], [$sos]],
                ['Hummus z pitą', 'Kremowy hummus, oliwa i ciepła pita', 19, ['Przystawki', 'Wegetariańskie']],
                ['Zupa z soczewicy', 'Turecka zupa z czerwonej soczewicy z cytryną', 16, ['Zupy', 'Wegetariańskie']],
                ['Baklava', '3 kawałki z orzechami i miodem', 17, ['Desery']],
                ['Ayran', 'Słony napój jogurtowy, 250 ml', 7, ['Napoje']],
            ],
        ],
        [
            'name' => 'Zielony Talerz',
            'description' => 'Zdrowe miski, sałatki i dania roślinne',
            'menu' => [
                ['Owsianka z owocami', 'Na mleku owsianym, z borówkami i masłem orzechowym', 19, ['Śniadania', 'Wegetariańskie']],
                ['Szakszuka', 'Jajka w pomidorach z papryką i pieczywem', 27, ['Śniadania', 'Wegetariańskie']],
                ['Sałatka grecka', 'Feta, oliwki, pomidory, ogórek i oregano', 27, ['Sałatki', 'Wegetariańskie']],
                ['Sałatka Cezar', 'Kurczak, sałata rzymska, parmezan i grzanki', 32, ['Sałatki']],
                ['Krem z dyni', 'Z mleczkiem kokosowym i pestkami dyni', 18, ['Zupy', 'Wegetariańskie']],
                ['Miska buddy', 'Komosa, pieczone bataty, hummus i awokado', 34, ['Dania główne', 'Wegetariańskie']],
                ['Curry z ciecierzycą', 'Łagodne curry ze szpinakiem i ryżem', 31, ['Dania główne', 'Wegetariańskie']],
                ['Sok pomarańczowy', 'Świeżo wyciskany, 300 ml', 16, ['Napoje']],
            ],
        ],
        [
            'name' => 'Smak Orientu',
            'description' => 'Dania z woka, curry i azjatyckie zupy',
            'menu' => [
                ['Sajgonki', '4 chrupiące sajgonki z mięsem i sosem słodko-kwaśnym', 18, ['Przystawki']],
                ['Zupa tom yum', 'Pikantna tajska zupa z krewetkami i trawą cytrynową', 26, ['Zupy']],
                ['Ramen z wieprzowiną', 'Bulion, makaron, boczek, jajko i szczypiorek', 38, ['Zupy', 'Dania główne']],
                ['Pad thai z kurczakiem', 'Makaron ryżowy, jajko, orzeszki i limonka', 36, ['Dania główne'], [$porcja]],
                ['Kurczak w pięciu smakach', 'Z warzywami z woka i ryżem jaśminowym', 34, ['Dania główne'], [$porcja]],
                ['Wołowina po seczuańsku', 'Na ostro, z papryką i ryżem', 39, ['Dania główne'], [$porcja]],
                ['Tofu z warzywami', 'Smażone tofu, brokuły i sos sojowy', 31, ['Dania główne', 'Wegetariańskie'], [$porcja]],
                ['Herbata jaśminowa', 'Dzbanek, 500 ml', 13, ['Kawa i herbata']],
            ],
        ],
        [
            'name' => 'Bar Rybny Kuter',
            'description' => 'Ryby i owoce morza jak nad Bałtykiem',
            'menu' => [
                ['Śledź w śmietanie', 'Z jabłkiem, cebulą i pieczywem', 19, ['Przystawki']],
                ['Krewetki w maśle', 'Z czosnkiem, pietruszką i bagietką', 36, ['Przystawki']],
                ['Kalmary w cieście', 'Z sosem czosnkowym i cytryną', 33, ['Przystawki']],
                ['Zupa rybna', 'Z dorszem, łososiem i warzywami', 24, ['Zupy']],
                ['Sałatka z tuńczykiem', 'Tuńczyk, jajko, fasolka i oliwki', 31, ['Sałatki']],
                ['Dorsz z frytkami', 'W chrupiącej panierce, z surówką', 39, ['Dania główne']],
                ['Łosoś z grilla', 'Z opiekanymi ziemniakami i sosem koperkowym', 47, ['Dania główne']],
                ['Lemoniada cytrynowa', 'Z miętą i lodem, 400 ml', 13, ['Napoje']],
            ],
        ],
        [
            'name' => 'Kawiarnia Ziarenko',
            'description' => 'Świeżo palona kawa, śniadania i domowe ciasta',
            'menu' => [
                ['Espresso', 'Podwójne, z ziaren z Brazylii', 10, ['Kawa i herbata']],
                ['Cappuccino', 'Espresso ze spienionym mlekiem', 14, ['Kawa i herbata'], [$kawa, $mleko]],
                ['Latte', 'Delikatna kawa z dużą ilością mleka', 16, ['Kawa i herbata'], [$kawa, $mleko]],
                ['Herbata zimowa', 'Z pomarańczą, goździkami i miodem', 15, ['Kawa i herbata']],
                ['Croissant z szynką', 'Maślany croissant z szynką i serem', 19, ['Śniadania']],
                ['Tost z awokado', 'Na chlebie na zakwasie, z jajkiem w koszulce', 26, ['Śniadania', 'Wegetariańskie']],
                ['Sernik krakowski', 'Na kruchym spodzie, z rodzynkami', 18, ['Desery']],
                ['Szarlotka na ciepło', 'Z cynamonem i gałką lodów', 19, ['Desery'], [$deser]],
            ],
        ],
        [
            'name' => 'Lodziarnia Śnieżka',
            'description' => 'Rzemieślnicze lody, gofry i koktajle',
            'menu' => [
                ['Lody waniliowe', '2 gałki z prawdziwą wanilią', 13, ['Desery'], [$deser]],
                ['Lody pistacjowe', '2 gałki z pistacjami z Sycylii', 16, ['Desery'], [$deser]],
                ['Sorbet malinowy', '2 gałki, bez mleka i glutenu', 13, ['Desery', 'Wegetariańskie']],
                ['Gofr klasyczny', 'Chrupiący, z cukrem pudrem', 14, ['Desery'], [$deser]],
                ['Gofr z truskawkami', 'Z bitą śmietaną i świeżymi truskawkami', 22, ['Desery']],
                ['Naleśniki z twarogiem', '3 naleśniki z waniliowym twarogiem', 23, ['Desery', 'Śniadania'], [$deser]],
                ['Koktajl truskawkowy', 'Z lodami i mlekiem, 400 ml', 18, ['Napoje']],
                ['Kawa mrożona', 'Espresso, mleko i gałka lodów waniliowych', 19, ['Kawa i herbata', 'Napoje']],
            ],
        ],
    ],
];
