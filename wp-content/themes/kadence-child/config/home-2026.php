<?php
/**
 * Treści strony głównej (wersja 2026), PL i EN.
 * Teksty edytuje się tutaj. front-page.php wybiera język z Polylang.
 */

return [
    'pl' => [
        'seo' => [
            'title'       => 'Agencja PR i doradztwo komunikacyjne, Warszawa | TrustedONE',
            'description' => 'TrustedONE to agencja PR z Warszawy. Strategia komunikacji, media relations i komunikacja kryzysowa. Każdy projekt prowadzi partner z 25-letnim doświadczeniem.',
        ],
        'nav' => [
            ['label' => 'Usługi', 'anchor' => 'uslugi'],
            ['label' => 'Doświadczenie', 'anchor' => 'projekty'],
            ['label' => 'Zespół', 'anchor' => 'zespol'],
            ['label' => 'Trendy', 'anchor' => 'trendy'],
            ['label' => 'Kontakt', 'anchor' => 'kontakt'],
        ],
        'menu_label' => 'Menu',
        'skip' => 'Przejdź do treści',
        'hero' => [
            'kicker'      => 'TrustedONE · Warszawa',
            'title'       => 'Agencja PR i doradztwo komunikacyjne',
            'description' => 'Strategia komunikacji, media relations i komunikacja kryzysowa dla firm i instytucji. Każdy projekt prowadzi partner z 25-letnim doświadczeniem w mediach i PR.',
            'cta'         => 'Porozmawiajmy',
        ],
        'services' => [
            'title' => 'Usługi',
            'items' => [
                ['icon' => 'doradztwo-strategiczne', 'title' => 'Strategia i doradztwo komunikacyjne', 'text' => 'Strategie komunikacji, pozycjonowanie firm i ekspertów, mapowanie interesariuszy, public affairs.'],
                ['icon' => 'rozmowa', 'title' => 'Media relations', 'text' => 'Relacje z dziennikarzami, informacje prasowe, przygotowanie rzeczników i szkolenia medialne.'],
                ['icon' => 'komunikacja-kryzysowa', 'title' => 'Komunikacja kryzysowa', 'text' => 'Plany na wypadek kryzysu, szkolenia zespołów i wsparcie w trakcie kryzysu.'],
                ['icon' => 'efektywna-komunikacja-wspierajaca-zrownowazony-rozwoj', 'title' => 'Branże regulowane i ESG', 'text' => 'Komunikacja w finansach, ubezpieczeniach, energetyce i gospodarce odpadowej. Raporty ESG, monitoring mediów i analizy.'],
            ],
        ],
        'approach' => [
            'title' => 'Jak pracujemy',
            'items' => [
                ['icon' => 'odpowiedzialnosc', 'title' => 'Projekt prowadzi partner', 'text' => 'Ta sama osoba odpowiada za projekt od pierwszego spotkania do raportu końcowego.'],
                ['icon' => 'zaufanie', 'title' => 'Cele ustalamy na starcie', 'text' => 'Zaczynamy od oczekiwań i mierników, potem regularnie raportujemy wyniki.'],
                ['icon' => 'wspolpraca', 'title' => 'Zespół dobrany do zadania', 'text' => 'Do projektu dołączają eksperci branżowi, trenerzy medialni i analitycy danych.'],
            ],
        ],
        'projects' => [
            'title' => 'Wybrane projekty',
            'items' => [
                ['name' => 'ElektroEko S.A.', 'text' => 'Doradztwo strategiczne w gospodarce odpadowej i surowcowej.'],
                ['name' => 'Otovo', 'text' => 'Wprowadzenie europejskiej platformy instalacji fotowoltaicznych na rynek polski.'],
                ['name' => 'Globalna firma z branży urban mining', 'text' => 'Pełna obsługa komunikacyjna.'],
                ['name' => 'Startup technologiczny o wycenie powyżej 1 mld USD', 'text' => 'IT i HR. Zarządzanie komunikacją.'],
                ['name' => 'Dostawca płatności bezgotówkowych', 'text' => 'Komunikacja korzyści dla firm i konsumentów.'],
                ['name' => 'Nowa marka ubezpieczeniowa', 'text' => 'Wsparcie przy wejściu na rynek polski.'],
            ],
            'note' => 'Nazwy części klientów pomijamy ze względu na poufność.',
        ],
        'team' => [
            'title' => 'Kto prowadzi projekty',
            'name'  => 'Bartosz Lewicki',
            'role'  => 'Partner i współzałożyciel TrustedONE',
            'bio'   => 'Od 25 lat pracuje w mediach, PR i komunikacji korporacyjnej. Zaczynał w TVN, TVP i RMF FM, potem kierował komunikacją w OneMulti i Grupie ENERIS. Specjalizuje się w komunikacji kryzysowej, strategii i relacjach z mediami. Laureat Golden IPRA Award 2024 za kampanię społeczną „To Twój Wybór”.',
            'photo_desktop' => '/wp-content/uploads/redesign-images/team/bartosz-lewicki_720.webp',
            'photo_mobile'  => '/wp-content/uploads/redesign-images/team/bartosz-lewicki_500.webp',
        ],
        'trends' => [
            'title' => 'Trendy w naszych branżach',
            'tabs'  => [
                'biznes'      => 'Biznes i finanse',
                'esg'         => 'ESG i energia',
                'technologia' => 'Technologia',
            ],
            'media_title' => 'Media',
            'media_sub'   => 'Najczęstsze tematy w polskich mediach, co 12 godzin',
            'search_title' => 'Wyszukiwania',
            'search_sub'   => 'Zapytania w Google w Polsce, co 1–2 godziny',
            'loading'  => 'Ładowanie…',
            'empty'    => 'Brak danych w tej chwili.',
            'new'      => 'nowy',
            'rising'   => 'rośnie',
            'falling'  => 'spada',
            'stable'   => 'stabilny',
            'updated'  => 'Aktualizacja',
            'more'     => 'Pełna chmura trendów',
            'more_url' => '/chmura/',
        ],
        'contact' => [
            'title' => 'Porozmawiajmy o Twoim projekcie',
            'text'  => 'Napisz, czego dotyczy sprawa, a umówimy rozmowę.',
            'email' => 'kontakt@trustedone.pl',
            'linkedin' => 'https://www.linkedin.com/in/bartosz-lewicki-pr/',
            'city'  => 'Warszawa',
        ],
        'footer' => [
            'privacy_label' => 'Polityka prywatności',
            'privacy_url'   => '/polityka-prywatnosci/',
            'ai_note' => 'Stronę zaprojektowaliśmy i zakodowaliśmy z pomocą narzędzi AI: Claude Code, OpenAI Codex i Google Gemini. Traktujemy je jak część warsztatu i pomagamy klientom wdrażać je w komunikacji.',
        ],
    ],

    'en' => [
        'seo' => [
            'title'       => 'PR agency and communications consultancy in Warsaw | TrustedONE',
            'description' => 'TrustedONE is a PR agency in Warsaw, Poland. Communications strategy, media relations and crisis communications. Every project is led by a partner with 25 years of experience.',
        ],
        'nav' => [
            ['label' => 'Services', 'anchor' => 'uslugi'],
            ['label' => 'Experience', 'anchor' => 'projekty'],
            ['label' => 'Team', 'anchor' => 'zespol'],
            ['label' => 'Trends', 'anchor' => 'trendy'],
            ['label' => 'Contact', 'anchor' => 'kontakt'],
        ],
        'menu_label' => 'Menu',
        'skip' => 'Skip to content',
        'hero' => [
            'kicker'      => 'TrustedONE · Warsaw',
            'title'       => 'PR agency and communications consultancy in Poland',
            'description' => 'Communications strategy, media relations and crisis communications for companies and institutions. Every project is led by a partner with 25 years of experience in media and PR.',
            'cta'         => "Let's talk",
        ],
        'services' => [
            'title' => 'Services',
            'items' => [
                ['icon' => 'doradztwo-strategiczne', 'title' => 'Communications strategy and advisory', 'text' => 'Communications strategies, company and expert positioning, stakeholder mapping, public affairs.'],
                ['icon' => 'rozmowa', 'title' => 'Media relations', 'text' => 'Journalist relations, press releases, spokesperson preparation and media training.'],
                ['icon' => 'komunikacja-kryzysowa', 'title' => 'Crisis communications', 'text' => 'Crisis plans, team training and support while a crisis unfolds.'],
                ['icon' => 'efektywna-komunikacja-wspierajaca-zrownowazony-rozwoj', 'title' => 'Regulated sectors and ESG', 'text' => 'Communications in finance, insurance, energy and waste management. ESG reporting, media monitoring and analysis.'],
            ],
        ],
        'approach' => [
            'title' => 'How we work',
            'items' => [
                ['icon' => 'odpowiedzialnosc', 'title' => 'A partner leads the project', 'text' => 'One person is responsible from the first meeting to the final report.'],
                ['icon' => 'zaufanie', 'title' => 'Goals agreed at the start', 'text' => 'We begin with expectations and metrics, then report results regularly.'],
                ['icon' => 'wspolpraca', 'title' => 'A team built for the task', 'text' => 'Sector experts, media trainers and data analysts join as the project requires.'],
            ],
        ],
        'projects' => [
            'title' => 'Selected projects',
            'items' => [
                ['name' => 'ElektroEko S.A.', 'text' => 'Strategic advisory in waste and raw materials management.'],
                ['name' => 'Otovo', 'text' => 'Launch of a European solar installation marketplace in Poland.'],
                ['name' => 'Global urban mining company', 'text' => 'Full communications support.'],
                ['name' => 'Technology startup valued above USD 1 billion', 'text' => 'IT and HR. Communications management.'],
                ['name' => 'Cashless payments provider', 'text' => 'Communicating benefits for businesses and consumers.'],
                ['name' => 'New insurance brand', 'text' => 'Support for its entry into the Polish market.'],
            ],
            'note' => 'Some client names are withheld for confidentiality.',
        ],
        'team' => [
            'title' => 'Who leads the projects',
            'name'  => 'Bartosz Lewicki',
            'role'  => 'Partner and co-founder of TrustedONE',
            'bio'   => 'He has worked in media, PR and corporate communications for 25 years. He started at TVN, TVP and RMF FM, then led communications at OneMulti and ENERIS Group. He specialises in crisis communications, strategy and media relations. Winner of the Golden IPRA Award 2024 for the social campaign "To Twój Wybór" (It\'s Your Choice).',
            'photo_desktop' => '/wp-content/uploads/redesign-images/team/bartosz-lewicki_720.webp',
            'photo_mobile'  => '/wp-content/uploads/redesign-images/team/bartosz-lewicki_500.webp',
        ],
        'trends' => [
            'title' => 'Trends in our sectors',
            'tabs'  => [
                'biznes'      => 'Business and finance',
                'esg'         => 'ESG and energy',
                'technologia' => 'Technology',
            ],
            'media_title' => 'Media',
            'media_sub'   => 'Top topics in Polish media, every 12 hours',
            'search_title' => 'Searches',
            'search_sub'   => 'Google queries in Poland, every 1–2 hours',
            'loading'  => 'Loading…',
            'empty'    => 'No data at the moment.',
            'new'      => 'new',
            'rising'   => 'rising',
            'falling'  => 'falling',
            'stable'   => 'stable',
            'updated'  => 'Updated',
            'more'     => 'Full trend cloud',
            'more_url' => '/chmura/',
        ],
        'contact' => [
            'title' => 'Tell us about your project',
            'text'  => 'Write to us about your needs and we will arrange a call.',
            'email' => 'kontakt@trustedone.pl',
            'linkedin' => 'https://www.linkedin.com/in/bartosz-lewicki-pr/',
            'city'  => 'Warsaw, Poland',
        ],
        'footer' => [
            'privacy_label' => 'Privacy policy',
            'privacy_url'   => '/polityka-prywatnosci/',
            'ai_note' => 'We designed and coded this site with AI tools: Claude Code, OpenAI Codex and Google Gemini. We treat them as part of our toolkit and help clients use them in communications.',
        ],
    ],
];
