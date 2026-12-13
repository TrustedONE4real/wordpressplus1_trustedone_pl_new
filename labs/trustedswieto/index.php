<?php
/**
 * TrustedONE Holidays API
 * Returns unusual/fun holidays for a given date
 *
 * Usage: /labs/trustedswieto/?date=YYYYMMDD&lang=pl|en
 * Response: { "date": "YYYYMMDD", "display": " | Today: [name]", "holiday": "[name]" }
 *
 * ACCESS CONTROL:
 * - Internal requests (X-Internal-Request header) - always allowed
 * - External requests - controlled by $EXTERNAL_API_ENABLED and $EXTERNAL_API_UNTIL
 */

// ========== API ACCESS CONTROL ==========
$EXTERNAL_API_ENABLED = true;  // Set to false to block external API requests
$EXTERNAL_API_UNTIL = null;     // Set to 'YYYY-MM-DD HH:MM:SS' to enable until specific date, or null for indefinite

// Allowed domains (when external API is disabled, these are still allowed)
$ALLOWED_DOMAINS = [
    'trustedone.pl',
    'staging.trustedone.pl',
    'localhost',
    '127.0.0.1'
];

// Check if request is internal (from calendar.php or other internal pages)
$isInternalRequest = isset($_SERVER['HTTP_X_INTERNAL_REQUEST']) && $_SERVER['HTTP_X_INTERNAL_REQUEST'] === 'trustedone-holidays-v1';

// Get referer/origin for external request validation
$referer = $_SERVER['HTTP_REFERER'] ?? '';
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$requestSource = $referer ?: $origin;

// Check if from allowed domain
$isAllowedDomain = false;
foreach ($ALLOWED_DOMAINS as $domain) {
    if (strpos($requestSource, $domain) !== false) {
        $isAllowedDomain = true;
        break;
    }
}

// Check if external API access has expired
$externalApiActive = $EXTERNAL_API_ENABLED;
if ($EXTERNAL_API_UNTIL !== null) {
    $expiryTime = strtotime($EXTERNAL_API_UNTIL);
    if ($expiryTime && time() > $expiryTime) {
        $externalApiActive = false;
    }
}

// Block external requests if API is disabled (unless from allowed domain or internal)
if (!$isInternalRequest && !$isAllowedDomain && !$externalApiActive) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(403);
    echo json_encode([
        'error' => 'API access restricted',
        'message' => 'External API access is currently disabled. Visit https://labs.trustedone.pl for the calendar.',
        'calendar_url' => '/labs/trustedswieto/calendar.php'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

// Get parameters
$dateInput = $_GET['date'] ?? date('Ymd');
$lang = $_GET['lang'] ?? 'pl';
$lang = in_array($lang, ['pl', 'en']) ? $lang : 'pl';

// Validate format
if (!preg_match('/^\d{8}$/', $dateInput)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid date format. Expected YYYYMMDD.']);
    exit;
}

$year = (int)substr($dateInput, 0, 4);
$month = (int)substr($dateInput, 4, 2);
$day = (int)substr($dateInput, 6, 2);

// Validate date
if (!checkdate($month, $day, $year)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid date.']);
    exit;
}

$date = new DateTime("$year-$month-$day");

// ========== TRANSLATIONS ==========
$translations = [
    // Movable holidays
    'Dzień Sprzątania Biurka' => 'Clean Off Your Desk Day',
    'Światowy Dzień Trędowatych' => 'World Leprosy Day',
    'Dzień Bezpiecznego Internetu' => 'Safer Internet Day',
    'Dzień Naleśnika' => 'Pancake Day',
    'Ogólnopolski Dzień Trzeźwości' => 'National Sobriety Day',
    'Światowy Dzień Nerek' => 'World Kidney Day',
    'Światowy Dzień Pracy Socjalnej' => 'World Social Work Day',
    'Godzina dla Ziemi' => 'Earth Hour',
    'Dzień Leśnika i Drzewiarza' => 'Forester Day',
    'Międzynarodowy Dzień Tuby' => 'International Tuba Day',
    'Światowy Dzień Śmiechu' => 'World Laughter Day',
    'Światowy Dzień Sprawiedliwego Handlu' => 'World Fair Trade Day',
    'Światowy Dzień Pamięci o Zmarłych na AIDS' => 'AIDS Memorial Day',
    'Europejski Dzień Sąsiada' => 'European Neighbours Day',
    'Światowy Dzień Biegania' => 'Global Running Day',
    'Dzień Pączka' => 'Doughnut Day',
    'Dzień Chemika' => 'Chemist Day',
    'Dzień Marynarki Wojennej' => 'Navy Day',
    'Międzynarodowy Dzień Spółdzielczości' => 'International Day of Cooperatives',
    'Dzień Administratora' => 'System Administrator Appreciation Day',
    'Międzynarodowy Dzień Piwa i Piwowara' => 'International Beer Day',
    'Dzień Musztardy' => 'National Mustard Day',
    'Dzień Siostry' => 'Sisters Day',
    'Międzynarodowy Dzień Latarni Morskich' => 'International Lighthouse Day',
    'Dzień Spieczonego Bliźniaka' => 'Burnt Twin Day',
    'Światowy Dzień Pozyskiwania Talentów' => 'World Talent Acquisition Day',
    'Światowy Dzień Pierwszej Pomocy' => 'World First Aid Day',
    'Światowy Dzień Programisty' => 'Programmer Day',
    'Dzień Szacunku dla Ludzi Starszych' => 'Respect for the Elderly Day',
    'Międzynarodowy Dzień Głuchych' => 'International Day of the Deaf',
    'Światowy Dzień Architektury' => 'World Architecture Day',
    'Światowy Dzień Uśmiechu' => 'World Smile Day',
    'Dzień Polskiej Harcerki' => 'Polish Girl Scout Day',
    'Dzień Kolumba' => 'Columbus Day',
    'Międzynarodowy Dzień Mediacji' => 'International Mediation Day',
    'Światowy Dzień Jakości' => 'World Quality Day',
    'Światowy Dzień Rzucania Palenia Tytoniu' => 'Great American Smokeout',
    'Międzynarodowy Dzień bez Zakupów' => 'Buy Nothing Day',

    // Fixed holidays - January
    'Światowy Dzień Kaca' => 'National Hangover Day',
    'Światowy Dzień Pokoju' => 'World Day of Peace',
    'Międzynarodowy Dzień Introwertyka' => 'World Introvert Day',
    'Dzień Filatelisty' => 'Philatelist Day',
    'Dzień Dziwaka' => 'Freak Day',
    'Dzień Elvisa Presleya' => 'Elvis Presley Day',
    'Dzień Gorzkiej Czekolady' => 'National Bittersweet Chocolate Day',
    'Dzień Polskiej Wódki' => 'Polish Vodka Day',
    'Dzień Osób Nieśmiałych' => 'Shy People Day',
    'Dzień Wikipedii' => 'Wikipedia Day',
    'Dzień Kubusia Puchatka' => 'Winnie the Pooh Day',
    'Dzień Bigosu' => 'Bigos Day',
    'Dzień bez Opakowań Foliowych' => 'Plastic-Free Day',
    'Dzień Prawienia Komplementów' => 'Compliment Day',
    'Dzień Sekretarki i Asystentki' => 'Administrative Professionals Day',
    'Międzynarodowy Dzień Pamięci o Ofiarach Holokaustu' => 'International Holocaust Remembrance Day',
    'Międzynarodowy Dzień Przytulania' => 'National Hugging Day',

    // February
    'Dzień Pozytywnego Myślenia' => 'Positive Thinking Day',
    'Dzień Świstaka' => 'Groundhog Day',
    'Światowy Dzień Nutelli' => 'World Nutella Day',
    'Dzień Boba Marleya' => 'Bob Marley Day',
    'Międzynarodowy Dzień Pizzy' => 'International Pizza Day',
    'Dzień Pantoflarza' => 'Henpecked Husband Day',
    'Międzynarodowy Dzień Dojeżdżania Rowerem do Pracy Zimą' => 'Winter Bike to Work Day',
    'Europejski Dzień Numeru Alarmowego 112' => 'European 112 Day',
    'Dzień Kobiety w Nauce' => 'Women in Science Day',
    'Światowy Dzień Radia' => 'World Radio Day',
    'Dzień Chorych na Padaczkę' => 'Epilepsy Awareness Day',
    'Dzień Singla' => 'Singles Awareness Day',
    'Międzynarodowy Dzień Kota' => 'International Cat Day',
    'Dzień Baterii' => 'Battery Day',
    'Światowy Dzień Sprawiedliwości Społecznej' => 'World Day of Social Justice',
    'Międzynarodowy Dzień Języka Ojczystego' => 'International Mother Language Day',
    'Dzień Myśli Braterskiej' => 'World Thinking Day',
    'Ogólnopolski Dzień Walki z Depresją' => 'National Depression Awareness Day',
    'Światowy Dzień Organizacji Pozarządowych' => 'World NGO Day',
    'Dzień Wiedzy o Anosmii' => 'Anosmia Awareness Day',
    'Dzień Niedźwiedzia Polarnego' => 'International Polar Bear Day',
    'Dzień Roku Przestępnego' => 'Leap Day',

    // March
    'Dzień Żołnierzy Wyklętych' => 'Cursed Soldiers Day',
    'Dzień Piegów' => 'Freckle Day',
    'Międzynarodowy Dzień Pisarzy' => 'World Writers Day',
    'Światowy Dzień Inżyniera' => 'World Engineering Day',
    'Dzień Teściowej' => 'Mother-in-Law Day',
    'Dzień Dentysty' => 'Dentist Day',
    'Międzynarodowy Dzień Praw Kobiet' => 'International Women\'s Day',
    'Dzień Osób Rudych' => 'Redhead Day',
    'Międzynarodowy Dzień Całowania w Czoło' => 'International Forehead Kiss Day',
    'Dzień Sołtysa' => 'Village Head Day',
    'Światowy Dzień Drzemki w Pracy' => 'National Napping Day',
    'Dzień Liczby Pi' => 'Pi Day',
    'Światowy Dzień Konsumenta' => 'World Consumer Rights Day',
    'Dzień Świętego Patryka' => 'St. Patrick\'s Day',
    'Europejski Dzień Mózgu' => 'European Brain Day',
    'Dzień Wędkarza' => 'Angler\'s Day',
    'Dzień Bez Mięsa' => 'Meatless Day',
    'Międzynarodowy Dzień Wróbla' => 'World Sparrow Day',
    'Światowy Dzień Żaby' => 'World Frog Day',
    'Dzień Wagarowicza' => 'Truancy Day',
    'Światowy Dzień Zespołu Downa' => 'World Down Syndrome Day',
    'Międzynarodowy Dzień Poezji' => 'World Poetry Day',
    'Światowy Dzień Wody' => 'World Water Day',
    'Światowy Dzień Meteorologii' => 'World Meteorological Day',
    'Dzień Przyjaźni Polsko-Węgierskiej' => 'Polish-Hungarian Friendship Day',
    'Dzień Czytania Tolkiena' => 'Tolkien Reading Day',
    'Międzynarodowy Dzień Teatru' => 'World Theatre Day',
    'Dzień Bez Kłamstwa' => 'No Lies Day',
    'Dzień Metalowca' => 'Metalhead Day',
    'Dzień Budyniu' => 'Pudding Day',

    // April
    'Międzynarodowy Dzień Ptaków' => 'International Bird Day',
    'Prima Aprilis' => 'April Fools\' Day',
    'Międzynarodowy Dzień Książki Dla Dzieci' => 'International Children\'s Book Day',
    'Światowy Dzień Świadomości Autyzmu' => 'World Autism Awareness Day',
    'Dzień Drzewa' => 'Tree Day',
    'Dzień Pracownika Służby Zdrowia' => 'Healthcare Workers Day',
    'Międzynarodowy Dzień Bobrów' => 'International Beaver Day',
    'Międzynarodowy Dzień Romów' => 'International Romani Day',
    'Dzień Bandurka' => 'Potato Day',
    'Międzynarodowy Dzień Rodzeństwa' => 'International Siblings Day',
    'Dzień Czekolady' => 'Chocolate Day',
    'Międzynarodowy Dzień Kosmonautyki' => 'International Day of Human Space Flight',
    'Światowy Dzień Trzeźwości' => 'World Sobriety Day',
    'Dzień Czosnku' => 'Garlic Day',
    'Międzynarodowy Dzień Marihuany' => '420 Day',
    'Międzynarodowy Dzień Matki Ziemi' => 'International Mother Earth Day',
    'Światowy Dzień Książki' => 'World Book Day',
    'Dzień Koni' => 'Horse Day',
    'Dzień Sekretarki' => 'Secretary\'s Day',
    'Międzynarodowy Dzień Tańca' => 'International Dance Day',
    'Ogólnopolski Dzień Konia' => 'National Horse Day',
    'Międzynarodowy Dzień Jazzu' => 'International Jazz Day',

    // May
    'Święto Pracy' => 'Labour Day',
    'Święto Polskiej Flagi' => 'Polish Flag Day',
    'Dzień Słońca' => 'Sun Day',
    'Święto Konstytucji' => 'Constitution Day',
    'Międzynarodowy Dzień Gwiezdnych Wojen' => 'Star Wars Day',
    'Dzień Strażaka' => 'Firefighter\'s Day',
    'Międzynarodowy Dzień Położnika' => 'International Day of the Midwife',
    'Dzień Bez Makijażu' => 'No Makeup Day',
    'Międzynarodowy Dzień Bez Diety' => 'International No Diet Day',
    'Dzień Bibliotekarza i Bibliotek' => 'Librarian Day',
    'Dzień Unii Europejskiej' => 'Europe Day',
    'Światowy Dzień Przytulania' => 'World Hug Day',
    'Międzynarodowy Dzień Pielęgniarki i Położnej' => 'International Nurses Day',
    'Dzień Polskiej Niezapominajki' => 'Polish Forget-Me-Not Day',
    'Międzynarodowy Dzień Rodziny' => 'International Day of Families',
    'Międzynarodowy Dzień Telekomunikacji' => 'World Telecommunication Day',
    'Międzynarodowy Dzień Muzeów' => 'International Museum Day',
    'Światowy Dzień Pszczół' => 'World Bee Day',
    'Dzień Praw Zwierząt' => 'Animal Rights Day',
    'Dzień Pac-Mana' => 'Pac-Man Day',
    'Dzień Gota' => 'World Goth Day',
    'Dzień Spedytora' => 'Freight Forwarder Day',
    'Światowy Dzień Żółwia' => 'World Turtle Day',
    'Dzień Ręcznika' => 'Towel Day',
    'Dzień Matki' => 'Mother\'s Day',
    'Dzień Samorządu Terytorialnego' => 'Local Government Day',
    'Światowy Dzień bez Tytoniu' => 'World No Tobacco Day',
    'Międzynarodowy Dzień Blondynki' => 'International Blonde Day',

    // June
    'Dzień Dziecka' => 'Children\'s Day',
    'Światowy Dzień Mleka' => 'World Milk Day',
    'Dzień Sąsiada' => 'Neighbours Day',
    'Dzień bez Krawata' => 'No Tie Day',
    'Dzień Drukarza' => 'Printer\'s Day',
    'Światowy Dzień Ochrony Środowiska' => 'World Environment Day',
    'Dzień Slayera' => 'International Day of Slayer',
    'Światowy Dzień Pocałunku' => 'International Kissing Day',
    'Dzień Seksu' => 'Global Sex Day',
    'Dzień Lodów Czekoladowych' => 'Chocolate Ice Cream Day',
    'Dzień Informatyka' => 'IT Professional Day',
    'Dzień Przyjaciela' => 'Best Friends Day',
    'Dzień Księgowego' => 'Accountant\'s Day',
    'Światowy Dzień Krwiodawstwa' => 'World Blood Donor Day',
    'Dzień Wiatru' => 'Global Wind Day',
    'Światowy Dzień Uchodźcy' => 'World Refugee Day',
    'Międzynarodowe Święto Muzyki' => 'World Music Day',
    'Dzień Deskorolki' => 'Go Skateboarding Day',
    'Dzień Łaskotek' => 'Tickle Day',
    'Światowy Dzień Garbusa' => 'World VW Beetle Day',
    'Dzień Ojca' => 'Father\'s Day',
    'Dzień Stoczniowca' => 'Shipyard Worker Day',
    'Światowy Dzień Smerfa' => 'World Smurf Day',
    'Dzień Ratownika WOPR' => 'Lifeguard Day',
    'Dzień Motyla Kapustnika' => 'Cabbage Butterfly Day',

    // July
    'Międzynarodowy Dzień Psa' => 'International Dog Day',
    'Dzień Dziennikarza Sportowego' => 'Sports Journalist Day',
    'Międzynarodowy Dzień UFO' => 'World UFO Day',
    'Światowy Dzień Niczego' => 'World Do Nothing Day',
    'Święto Hot doga' => 'Hot Dog Day',
    'Światowy Dzień Czekolady' => 'World Chocolate Day',
    'Święto Żaby' => 'Frog Day',
    'Światowy Dzień Ludności' => 'World Population Day',
    'Światowy Dzień Węża' => 'World Snake Day',
    'Światowy Dzień Emoji' => 'World Emoji Day',
    'Międzynarodowy Dzień Nelsona Mandeli' => 'Nelson Mandela International Day',
    'Dzień Czerwonego Kapturka' => 'Little Red Riding Hood Day',
    'Dzień Czterookich' => 'Four Eyes Day',
    'Dzień Przybliżenia Liczby Pi' => 'Pi Approximation Day',
    'Dzień Włóczykija' => 'Wanderer Day',
    'Dzień Policjanta' => 'Police Officer Day',
    'Światowy Dzień Tequili' => 'World Tequila Day',
    'Dzień Bezpiecznego Kierowcy' => 'Safe Driver Day',
    'Dzień Czekolady Mlecznej' => 'Milk Chocolate Day',
    'Światowy Dzień Przyjaźni' => 'International Friendship Day',
    'Międzynarodowy Dzień Sernika' => 'National Cheesecake Day',

    // August
    'Narodowy Dzień Pamięci Powstania Warszawskiego' => 'Warsaw Uprising Anniversary',
    'Dzień Bielizny' => 'Underwear Day',
    'Międzynarodowy Dzień Ludności Tubylczej' => 'International Day of Indigenous Peoples',
    'Dzień Przewodnika Górskiego' => 'Mountain Guide Day',
    'Międzynarodowy Dzień Młodzieży' => 'International Youth Day',
    'Międzynarodowy Dzień Osób Leworęcznych' => 'International Left-Handers Day',
    'Święto Wojska Polskiego' => 'Polish Armed Forces Day',
    'Dzień Pozytywnie Zakręconych' => 'Positively Crazy Day',
    'Dzień Komara' => 'Mosquito Day',
    'Dzień Windowsa' => 'Windows Day',
    'Święto Lotnictwa Polskiego' => 'Polish Aviation Day',
    'Dzień Solidarności i Wolności' => 'Solidarity and Freedom Day',
    'Dzień Blogów' => 'Blog Day',

    // September
    'Pierwszy Dzień Szkoły' => 'First Day of School',
    'Międzynarodowy Dzień Dobroczynności' => 'International Day of Charity',
    'Dzień Walki z Prokrastynacją' => 'Fight Procrastination Day',
    'Dzień Marzyciela' => 'Dreamer\'s Day',
    'Światowy Dzień Wellbeingu' => 'World Wellbeing Day',
    'Światowy Dzień Zapobiegania Samobójstwom' => 'World Suicide Prevention Day',
    'Dzień Wojsk Lądowych' => 'Land Forces Day',
    'Dzień Prostaty' => 'Prostate Health Day',
    'Międzynarodowy Dzień Demokracji' => 'International Day of Democracy',
    'Dzień Warstwy Ozonowej' => 'International Day for the Preservation of the Ozone Layer',
    'Dzień Bluesa' => 'Blues Day',
    'Międzynarodowy Dzień Mówienia jak Pirat' => 'International Talk Like a Pirate Day',
    'Międzynarodowy Dzień Pokoju' => 'International Day of Peace',
    'Światowy Dzień Choroby Alzheimera' => 'World Alzheimer\'s Day',
    'Dzień bez Samochodu' => 'Car-Free Day',
    'Dożynki' => 'Harvest Festival',
    'Dzień Grzyba' => 'Mushroom Day',
    'Dzień Budowlańca' => 'Construction Worker Day',
    'Światowy Dzień Farmaceuty' => 'World Pharmacist Day',
    'Dzień Całowania Dziewczyn' => 'Kiss a Girl Day',
    'Światowy Dzień Antykoncepcji' => 'World Contraception Day',
    'Światowy Dzień Turystyki' => 'World Tourism Day',
    'Światowy Dzień Morza' => 'World Maritime Day',
    'Światowy Dzień Jabłka' => 'World Apple Day',
    'Dzień Hipochondryka' => 'Hypochondriac Day',
    'Dzień Chłopaka' => 'Boyfriend\'s Day',
    'Międzynarodowy Dzień Tłumacza' => 'International Translation Day',

    // October
    'Międzynarodowy Dzień Wegetarianizmu' => 'World Vegetarian Day',
    'Światowy Dzień Ptaków' => 'World Bird Day',
    'Międzynarodowy Dzień Muzyki' => 'International Music Day',
    'Międzynarodowy Dzień bez Przemocy' => 'International Day of Non-Violence',
    'Dzień Aniołów Stróżów' => 'Guardian Angel Day',
    'Międzynarodowy Dzień Zwierząt' => 'World Animal Day',
    'Światowy Dzień Poczty' => 'World Post Day',
    'Światowy Dzień Drzewa' => 'World Tree Day',
    'Dzień Zdrowia Psychicznego' => 'World Mental Health Day',
    'Dzień Coming Outu' => 'National Coming Out Day',
    'Dzień Bezpiecznego Komputera' => 'Computer Security Day',
    'Dzień Ratownika Medycznego' => 'Paramedic Day',
    'Międzynarodowy Dzień Bez Stanika' => 'No Bra Day',
    'Dzień Edukacji Narodowej' => 'National Education Day',
    'Światowy Dzień Białej Laski' => 'White Cane Safety Day',
    'Światowy Dzień Mycia Rąk' => 'Global Handwashing Day',
    'Światowy Dzień Żywności' => 'World Food Day',
    'Dzień Papieża Jana Pawła II' => 'Pope John Paul II Day',
    'Międzynarodowy Dzień Walki z Ubóstwem' => 'International Day for the Eradication of Poverty',
    'Światowy Dzień Statystyki' => 'World Statistics Day',
    'Dzień Leniwca' => 'International Sloth Day',
    'Dzień Bez Skarpetek' => 'No Socks Day',
    'Światowy Dzień Osób Jąkających' => 'International Stuttering Awareness Day',
    'Dzień Mola' => 'Mole Day',
    'Międzynarodowe Święto Roweru' => 'International Bicycle Day',
    'Dzień Kundelka' => 'National Mutt Day',
    'Dzień Makaronu' => 'World Pasta Day',
    'Światowy Dzień Oszczędzania' => 'World Savings Day',
    'Halloween' => 'Halloween',

    // November
    'Uroczystość Wszystkich Świętych' => 'All Saints\' Day',
    'Światowy Dzień Wegan' => 'World Vegan Day',
    'Dzień Zaduszny' => 'All Souls\' Day',
    'Święto Myśliwych' => 'Hunter\'s Day',
    'Dzień Taniego Wina' => 'Cheap Wine Day',
    'Dzień Postaci z Bajek' => 'Fairy Tale Character Day',
    'Światowy Dzień Feminizmu' => 'World Feminism Day',
    'Dzień Kotleta Schabowego' => 'Pork Cutlet Day',
    'Dzień Jeża' => 'Hedgehog Day',
    'Święto Niepodległości' => 'Independence Day',
    'Dzień Weteranów' => 'Veterans Day',
    'Światowy Dzień Zapalenia Płuc' => 'World Pneumonia Day',
    'Międzynarodowy Dzień Niewidomych' => 'International Day of the Blind',
    'Dzień Seniora' => 'Senior Citizens Day',
    'Dzień Tolerancji' => 'International Day for Tolerance',
    'Dzień Studenta' => 'International Students\' Day',
    'Dzień bez Długów' => 'Debt-Free Day',
    'Dzień Toalet' => 'World Toilet Day',
    'Międzynarodowy Dzień Mężczyzn' => 'International Men\'s Day',
    'Dzień Praw Dziecka' => 'Universal Children\'s Day',
    'Dzień Podchorążego' => 'Military Cadet Day',
    'Światowy Dzień Telewizji' => 'World Television Day',
    'Dzień Kredki' => 'Crayon Day',
    'Dzień Licealisty' => 'High School Student Day',
    'Dzień Pluszowego Misia' => 'Teddy Bear Day',
    'Dzień bez Futra' => 'Fur Free Friday',
    'Dzień Kolejarza' => 'Railway Worker Day',
    'Dzień Białych Skarpetek' => 'White Socks Day',

    // December
    'Światowy Dzień Walki z AIDS' => 'World AIDS Day',
    'Międzynarodowy Dzień Osób Niepełnosprawnych' => 'International Day of Persons with Disabilities',
    'Barbórka' => 'Saint Barbara\'s Day',
    'Międzynarodowy Dzień Wolontariusza' => 'International Volunteer Day',
    'Imieniny Mikołaja' => 'St. Nicholas Day',
    'Międzynarodowy Dzień Lotnictwa Cywilnego' => 'International Civil Aviation Day',
    'Dzień Praw Człowieka' => 'Human Rights Day',
    'Dzień Księgarza' => 'Bookstore Day',
    'Dzień Pamięci Ofiar Stanu Wojennego' => 'Martial Law Victims Remembrance Day',
    'Dzień bez Przekleństw' => 'No Swearing Day',
    'Dzień Emo' => 'Emo Day',
    'Dzień Ryby' => 'Fish Day',
    'Światowy Dzień Pozdrawiania Brunetek' => 'World Brunette Day',
    'Światowy Dzień Snowboardu' => 'World Snowboard Day',
    'Wigilia' => 'Christmas Eve',
    'Boże Narodzenie' => 'Christmas Day',
    'Dzień Odpoczynku po Świętach' => 'Post-Christmas Recovery Day',
    'Dzień Serka Wiejskiego' => 'Cottage Cheese Day',
    'Sylwester' => 'New Year\'s Eve',
    'Dzień bez Bielizny' => 'No Underwear Day',

    // Default fallback
    'Dzisiaj jest Twoje święto!' => 'Today is your day!',
];

// Function to translate holiday name
function translateHoliday($name, $translations, $lang) {
    if ($lang === 'en' && isset($translations[$name])) {
        return $translations[$name];
    }
    return $name;
}

// Calculate Easter for the year (Computus algorithm)
function calculateEaster($year) {
    $a = $year % 19;
    $b = floor($year / 100);
    $c = $year % 100;
    $d = floor($b / 4);
    $e = $b % 4;
    $f = floor(($b + 8) / 25);
    $g = floor(($b - $f + 1) / 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = floor($c / 4);
    $k = $c % 4;
    $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
    $m = floor(($a + 11 * $h + 22 * $l) / 451);
    $month = floor(($h + $l - 7 * $m + 114) / 31);
    $day = (($h + $l - 7 * $m + 114) % 31) + 1;
    return new DateTime("$year-$month-$day");
}

// Get nth weekday of month (1=first, 2=second, -1=last)
function getNthWeekdayOfMonth($year, $month, $weekday, $n) {
    $firstDay = new DateTime("$year-$month-01");
    $lastDay = new DateTime($firstDay->format('Y-m-t'));

    $matches = [];
    $current = clone $firstDay;

    while ($current <= $lastDay) {
        if ((int)$current->format('N') === $weekday) {
            $matches[] = clone $current;
        }
        $current->modify('+1 day');
    }

    if ($n === -1) {
        return end($matches) ?: null;
    }
    return $matches[$n - 1] ?? null;
}

// Weekday constants
define('MONDAY', 1);
define('TUESDAY', 2);
define('WEDNESDAY', 3);
define('THURSDAY', 4);
define('FRIDAY', 5);
define('SATURDAY', 6);
define('SUNDAY', 7);

$holidays = [];
$easter = calculateEaster($year);

// ========== MOVABLE HOLIDAYS ==========
$movableHolidays = [
    ['month' => 1, 'weekday' => MONDAY, 'n' => 2, 'name' => 'Dzień Sprzątania Biurka'],
    ['month' => 1, 'weekday' => SUNDAY, 'n' => -1, 'name' => 'Światowy Dzień Trędowatych'],
    ['month' => 2, 'weekday' => TUESDAY, 'n' => 2, 'name' => 'Dzień Bezpiecznego Internetu'],
    ['month' => 3, 'weekday' => THURSDAY, 'n' => 2, 'name' => 'Światowy Dzień Nerek'],
    ['month' => 3, 'weekday' => TUESDAY, 'n' => 3, 'name' => 'Światowy Dzień Pracy Socjalnej'],
    ['month' => 3, 'weekday' => SATURDAY, 'n' => -1, 'name' => 'Godzina dla Ziemi'],
    ['month' => 4, 'weekday' => SUNDAY, 'n' => 1, 'name' => 'Dzień Leśnika i Drzewiarza'],
    ['month' => 5, 'weekday' => FRIDAY, 'n' => 1, 'name' => 'Międzynarodowy Dzień Tuby'],
    ['month' => 5, 'weekday' => SUNDAY, 'n' => 1, 'name' => 'Światowy Dzień Śmiechu'],
    ['month' => 5, 'weekday' => SATURDAY, 'n' => 2, 'name' => 'Światowy Dzień Sprawiedliwego Handlu'],
    ['month' => 5, 'weekday' => SUNDAY, 'n' => 3, 'name' => 'Światowy Dzień Pamięci o Zmarłych na AIDS'],
    ['month' => 5, 'weekday' => TUESDAY, 'n' => -1, 'name' => 'Europejski Dzień Sąsiada'],
    ['month' => 6, 'weekday' => WEDNESDAY, 'n' => 1, 'name' => 'Światowy Dzień Biegania'],
    ['month' => 6, 'weekday' => FRIDAY, 'n' => 1, 'name' => 'Dzień Pączka'],
    ['month' => 6, 'weekday' => SUNDAY, 'n' => 1, 'name' => 'Dzień Chemika'],
    ['month' => 6, 'weekday' => SUNDAY, 'n' => -1, 'name' => 'Dzień Marynarki Wojennej'],
    ['month' => 7, 'weekday' => SATURDAY, 'n' => 1, 'name' => 'Międzynarodowy Dzień Spółdzielczości'],
    ['month' => 7, 'weekday' => FRIDAY, 'n' => -1, 'name' => 'Dzień Administratora'],
    ['month' => 8, 'weekday' => FRIDAY, 'n' => 1, 'name' => 'Międzynarodowy Dzień Piwa i Piwowara'],
    ['month' => 8, 'weekday' => SATURDAY, 'n' => 1, 'name' => 'Dzień Musztardy'],
    ['month' => 8, 'weekday' => SUNDAY, 'n' => 1, 'name' => 'Dzień Siostry'],
    ['month' => 8, 'weekday' => SUNDAY, 'n' => 3, 'name' => 'Międzynarodowy Dzień Latarni Morskich'],
    ['month' => 8, 'weekday' => SATURDAY, 'n' => -1, 'name' => 'Dzień Spieczonego Bliźniaka'],
    ['month' => 9, 'weekday' => WEDNESDAY, 'n' => 1, 'name' => 'Światowy Dzień Pozyskiwania Talentów'],
    ['month' => 9, 'weekday' => SATURDAY, 'n' => 2, 'name' => 'Światowy Dzień Pierwszej Pomocy'],
    ['month' => 9, 'weekday' => MONDAY, 'n' => 3, 'name' => 'Dzień Szacunku dla Ludzi Starszych'],
    ['month' => 9, 'weekday' => SUNDAY, 'n' => -1, 'name' => 'Międzynarodowy Dzień Głuchych'],
    ['month' => 10, 'weekday' => MONDAY, 'n' => 1, 'name' => 'Światowy Dzień Architektury'],
    ['month' => 10, 'weekday' => FRIDAY, 'n' => 1, 'name' => 'Światowy Dzień Uśmiechu'],
    ['month' => 10, 'weekday' => SUNDAY, 'n' => 1, 'name' => 'Dzień Polskiej Harcerki'],
    ['month' => 10, 'weekday' => MONDAY, 'n' => 2, 'name' => 'Dzień Kolumba'],
    ['month' => 10, 'weekday' => THURSDAY, 'n' => 3, 'name' => 'Międzynarodowy Dzień Mediacji'],
    ['month' => 11, 'weekday' => THURSDAY, 'n' => 2, 'name' => 'Światowy Dzień Jakości'],
    ['month' => 11, 'weekday' => THURSDAY, 'n' => 3, 'name' => 'Światowy Dzień Rzucania Palenia Tytoniu'],
    ['month' => 11, 'weekday' => SATURDAY, 'n' => -1, 'name' => 'Międzynarodowy Dzień bez Zakupów'],
];

foreach ($movableHolidays as $h) {
    $target = getNthWeekdayOfMonth($year, $h['month'], $h['weekday'], $h['n']);
    if ($target && $date->format('Y-m-d') === $target->format('Y-m-d')) {
        $holidays[] = $h['name'];
    }
}

// Easter-based holidays
$ashWednesday = (clone $easter)->modify('-46 days');
$shroveTuesday = (clone $ashWednesday)->modify('-1 day');
if ($date->format('Y-m-d') === $shroveTuesday->format('Y-m-d')) {
    $holidays[] = 'Dzień Naleśnika';
}

$holyMonday = (clone $easter)->modify('-6 days');
if ($date->format('Y-m-d') === $holyMonday->format('Y-m-d')) {
    $holidays[] = 'Ogólnopolski Dzień Trzeźwości';
}

// 256th day of year - Programmer Day
$dayOfYear = (int)$date->format('z') + 1;
if ($dayOfYear === 256) {
    $holidays[] = 'Światowy Dzień Programisty';
}

// ========== FIXED HOLIDAYS ==========
$fixedHolidays = [
    '01-01' => ['Światowy Dzień Kaca', 'Światowy Dzień Pokoju'],
    '01-02' => ['Międzynarodowy Dzień Introwertyka'],
    '01-06' => ['Dzień Filatelisty'],
    '01-07' => ['Dzień Dziwaka'],
    '01-08' => ['Dzień Elvisa Presleya'],
    '01-10' => ['Dzień Gorzkiej Czekolady'],
    '01-13' => ['Dzień Polskiej Wódki'],
    '01-14' => ['Dzień Osób Nieśmiałych'],
    '01-15' => ['Dzień Wikipedii'],
    '01-18' => ['Dzień Kubusia Puchatka'],
    '01-20' => ['Dzień Bigosu'],
    '01-23' => ['Dzień bez Opakowań Foliowych'],
    '01-24' => ['Dzień Prawienia Komplementów'],
    '01-25' => ['Dzień Sekretarki i Asystentki'],
    '01-27' => ['Międzynarodowy Dzień Pamięci o Ofiarach Holokaustu'],
    '01-31' => ['Międzynarodowy Dzień Przytulania'],
    '02-02' => ['Dzień Pozytywnego Myślenia', 'Dzień Świstaka'],
    '02-05' => ['Światowy Dzień Nutelli'],
    '02-06' => ['Dzień Boba Marleya'],
    '02-09' => ['Międzynarodowy Dzień Pizzy', 'Dzień Pantoflarza'],
    '02-10' => ['Międzynarodowy Dzień Dojeżdżania Rowerem do Pracy Zimą'],
    '02-11' => ['Europejski Dzień Numeru Alarmowego 112', 'Dzień Kobiety w Nauce'],
    '02-13' => ['Światowy Dzień Radia'],
    '02-14' => ['Dzień Chorych na Padaczkę'],
    '02-15' => ['Dzień Singla'],
    '02-17' => ['Międzynarodowy Dzień Kota'],
    '02-18' => ['Dzień Baterii'],
    '02-20' => ['Światowy Dzień Sprawiedliwości Społecznej'],
    '02-21' => ['Międzynarodowy Dzień Języka Ojczystego'],
    '02-22' => ['Dzień Myśli Braterskiej'],
    '02-23' => ['Ogólnopolski Dzień Walki z Depresją'],
    '02-27' => ['Światowy Dzień Organizacji Pozarządowych', 'Dzień Wiedzy o Anosmii', 'Dzień Niedźwiedzia Polarnego'],
    '02-29' => ['Dzień Roku Przestępnego'],
    '03-01' => ['Dzień Żołnierzy Wyklętych', 'Dzień Piegów'],
    '03-03' => ['Międzynarodowy Dzień Pisarzy'],
    '03-04' => ['Światowy Dzień Inżyniera'],
    '03-05' => ['Dzień Teściowej', 'Dzień Dentysty'],
    '03-08' => ['Międzynarodowy Dzień Praw Kobiet', 'Dzień Osób Rudych'],
    '03-10' => ['Międzynarodowy Dzień Całowania w Czoło'],
    '03-11' => ['Dzień Sołtysa'],
    '03-12' => ['Światowy Dzień Drzemki w Pracy'],
    '03-14' => ['Dzień Liczby Pi'],
    '03-15' => ['Światowy Dzień Konsumenta'],
    '03-17' => ['Dzień Świętego Patryka'],
    '03-18' => ['Europejski Dzień Mózgu'],
    '03-19' => ['Dzień Wędkarza'],
    '03-20' => ['Dzień Bez Mięsa', 'Międzynarodowy Dzień Wróbla', 'Światowy Dzień Żaby'],
    '03-21' => ['Dzień Wagarowicza', 'Światowy Dzień Zespołu Downa', 'Międzynarodowy Dzień Poezji'],
    '03-22' => ['Światowy Dzień Wody'],
    '03-23' => ['Światowy Dzień Meteorologii', 'Dzień Przyjaźni Polsko-Węgierskiej'],
    '03-25' => ['Dzień Czytania Tolkiena'],
    '03-27' => ['Międzynarodowy Dzień Teatru'],
    '03-28' => ['Dzień Bez Kłamstwa'],
    '03-29' => ['Dzień Metalowca'],
    '03-31' => ['Dzień Budyniu'],
    '04-01' => ['Międzynarodowy Dzień Ptaków', 'Prima Aprilis'],
    '04-02' => ['Międzynarodowy Dzień Książki Dla Dzieci', 'Światowy Dzień Świadomości Autyzmu'],
    '04-05' => ['Dzień Drzewa'],
    '04-07' => ['Dzień Pracownika Służby Zdrowia', 'Międzynarodowy Dzień Bobrów'],
    '04-08' => ['Międzynarodowy Dzień Romów'],
    '04-10' => ['Dzień Bandurka', 'Międzynarodowy Dzień Rodzeństwa'],
    '04-12' => ['Dzień Czekolady', 'Międzynarodowy Dzień Kosmonautyki'],
    '04-15' => ['Światowy Dzień Trzeźwości'],
    '04-19' => ['Dzień Czosnku'],
    '04-20' => ['Międzynarodowy Dzień Marihuany'],
    '04-22' => ['Międzynarodowy Dzień Matki Ziemi'],
    '04-23' => ['Światowy Dzień Książki', 'Dzień Koni'],
    '04-25' => ['Dzień Sekretarki'],
    '04-29' => ['Międzynarodowy Dzień Tańca'],
    '04-30' => ['Ogólnopolski Dzień Konia', 'Międzynarodowy Dzień Jazzu'],
    '05-01' => ['Święto Pracy'],
    '05-02' => ['Święto Polskiej Flagi'],
    '05-03' => ['Dzień Słońca', 'Święto Konstytucji'],
    '05-04' => ['Międzynarodowy Dzień Gwiezdnych Wojen', 'Dzień Strażaka'],
    '05-05' => ['Międzynarodowy Dzień Położnika', 'Dzień Bez Makijażu'],
    '05-06' => ['Międzynarodowy Dzień Bez Diety'],
    '05-08' => ['Dzień Bibliotekarza i Bibliotek'],
    '05-09' => ['Dzień Unii Europejskiej'],
    '05-10' => ['Światowy Dzień Przytulania'],
    '05-12' => ['Międzynarodowy Dzień Pielęgniarki i Położnej'],
    '05-15' => ['Dzień Polskiej Niezapominajki', 'Międzynarodowy Dzień Rodziny'],
    '05-17' => ['Międzynarodowy Dzień Telekomunikacji'],
    '05-18' => ['Międzynarodowy Dzień Muzeów'],
    '05-20' => ['Światowy Dzień Pszczół'],
    '05-22' => ['Dzień Praw Zwierząt', 'Dzień Pac-Mana', 'Dzień Gota'],
    '05-23' => ['Dzień Spedytora', 'Światowy Dzień Żółwia'],
    '05-25' => ['Dzień Ręcznika'],
    '05-26' => ['Dzień Matki'],
    '05-27' => ['Dzień Samorządu Terytorialnego'],
    '05-31' => ['Światowy Dzień bez Tytoniu', 'Międzynarodowy Dzień Blondynki'],
    '06-01' => ['Dzień Dziecka', 'Światowy Dzień Mleka'],
    '06-02' => ['Dzień Sąsiada', 'Dzień bez Krawata'],
    '06-04' => ['Dzień Drukarza'],
    '06-05' => ['Światowy Dzień Ochrony Środowiska'],
    '06-06' => ['Dzień Slayera', 'Światowy Dzień Pocałunku'],
    '06-07' => ['Dzień Seksu', 'Dzień Lodów Czekoladowych'],
    '06-08' => ['Dzień Informatyka'],
    '06-09' => ['Dzień Przyjaciela', 'Dzień Księgowego'],
    '06-14' => ['Światowy Dzień Krwiodawstwa'],
    '06-15' => ['Dzień Wiatru'],
    '06-20' => ['Światowy Dzień Uchodźcy'],
    '06-21' => ['Międzynarodowe Święto Muzyki', 'Dzień Deskorolki', 'Dzień Łaskotek'],
    '06-22' => ['Światowy Dzień Garbusa'],
    '06-23' => ['Dzień Ojca'],
    '06-25' => ['Dzień Stoczniowca', 'Światowy Dzień Smerfa'],
    '06-29' => ['Dzień Ratownika WOPR'],
    '06-30' => ['Dzień Motyla Kapustnika'],
    '07-01' => ['Międzynarodowy Dzień Psa'],
    '07-02' => ['Dzień Dziennikarza Sportowego', 'Międzynarodowy Dzień UFO'],
    '07-03' => ['Światowy Dzień Niczego'],
    '07-04' => ['Święto Hot doga'],
    '07-06' => ['Światowy Dzień Pocałunku'],
    '07-07' => ['Światowy Dzień Czekolady'],
    '07-08' => ['Święto Żaby'],
    '07-11' => ['Światowy Dzień Ludności'],
    '07-16' => ['Światowy Dzień Węża'],
    '07-17' => ['Światowy Dzień Emoji'],
    '07-18' => ['Międzynarodowy Dzień Nelsona Mandeli'],
    '07-19' => ['Dzień Czerwonego Kapturka'],
    '07-20' => ['Dzień Czterookich'],
    '07-22' => ['Dzień Przybliżenia Liczby Pi'],
    '07-23' => ['Dzień Włóczykija'],
    '07-24' => ['Dzień Policjanta', 'Światowy Dzień Tequili'],
    '07-25' => ['Dzień Bezpiecznego Kierowcy'],
    '07-28' => ['Dzień Czekolady Mlecznej'],
    '07-30' => ['Światowy Dzień Przyjaźni', 'Międzynarodowy Dzień Sernika'],
    '08-01' => ['Narodowy Dzień Pamięci Powstania Warszawskiego'],
    '08-05' => ['Dzień Bielizny'],
    '08-09' => ['Międzynarodowy Dzień Ludności Tubylczej'],
    '08-10' => ['Dzień Przewodnika Górskiego'],
    '08-12' => ['Międzynarodowy Dzień Młodzieży'],
    '08-13' => ['Międzynarodowy Dzień Osób Leworęcznych'],
    '08-15' => ['Święto Wojska Polskiego'],
    '08-17' => ['Dzień Pozytywnie Zakręconych'],
    '08-20' => ['Dzień Komara'],
    '08-24' => ['Dzień Windowsa'],
    '08-28' => ['Święto Lotnictwa Polskiego'],
    '08-31' => ['Dzień Solidarności i Wolności', 'Dzień Blogów'],
    '09-01' => ['Pierwszy Dzień Szkoły'],
    '09-05' => ['Międzynarodowy Dzień Dobroczynności'],
    '09-06' => ['Dzień Walki z Prokrastynacją'],
    '09-08' => ['Dzień Marzyciela', 'Światowy Dzień Wellbeingu'],
    '09-10' => ['Światowy Dzień Zapobiegania Samobójstwom'],
    '09-12' => ['Dzień Wojsk Lądowych'],
    '09-15' => ['Dzień Prostaty', 'Międzynarodowy Dzień Demokracji'],
    '09-16' => ['Dzień Warstwy Ozonowej', 'Dzień Bluesa'],
    '09-19' => ['Międzynarodowy Dzień Mówienia jak Pirat'],
    '09-21' => ['Międzynarodowy Dzień Pokoju', 'Światowy Dzień Choroby Alzheimera'],
    '09-22' => ['Dzień bez Samochodu'],
    '09-23' => ['Dożynki'],
    '09-24' => ['Dzień Grzyba'],
    '09-25' => ['Dzień Budowlańca', 'Światowy Dzień Farmaceuty'],
    '09-26' => ['Dzień Całowania Dziewczyn', 'Światowy Dzień Antykoncepcji'],
    '09-27' => ['Światowy Dzień Turystyki'],
    '09-28' => ['Światowy Dzień Morza', 'Światowy Dzień Jabłka'],
    '09-29' => ['Dzień Hipochondryka'],
    '09-30' => ['Dzień Chłopaka', 'Międzynarodowy Dzień Tłumacza'],
    '10-01' => ['Międzynarodowy Dzień Wegetarianizmu', 'Światowy Dzień Ptaków', 'Międzynarodowy Dzień Muzyki'],
    '10-02' => ['Międzynarodowy Dzień bez Przemocy', 'Dzień Aniołów Stróżów'],
    '10-04' => ['Międzynarodowy Dzień Zwierząt'],
    '10-09' => ['Światowy Dzień Poczty'],
    '10-10' => ['Światowy Dzień Drzewa', 'Dzień Zdrowia Psychicznego'],
    '10-11' => ['Dzień Coming Outu'],
    '10-12' => ['Dzień Bezpiecznego Komputera'],
    '10-13' => ['Dzień Ratownika Medycznego', 'Międzynarodowy Dzień Bez Stanika'],
    '10-14' => ['Dzień Edukacji Narodowej'],
    '10-15' => ['Światowy Dzień Białej Laski', 'Światowy Dzień Mycia Rąk'],
    '10-16' => ['Światowy Dzień Żywności', 'Dzień Papieża Jana Pawła II'],
    '10-17' => ['Międzynarodowy Dzień Walki z Ubóstwem'],
    '10-20' => ['Światowy Dzień Statystyki', 'Dzień Leniwca'],
    '10-21' => ['Dzień Bez Skarpetek'],
    '10-22' => ['Światowy Dzień Osób Jąkających'],
    '10-23' => ['Dzień Mola'],
    '10-24' => ['Międzynarodowe Święto Roweru'],
    '10-25' => ['Dzień Kundelka', 'Dzień Makaronu'],
    '10-31' => ['Światowy Dzień Oszczędzania', 'Halloween'],
    '11-01' => ['Uroczystość Wszystkich Świętych', 'Światowy Dzień Wegan'],
    '11-02' => ['Dzień Zaduszny'],
    '11-03' => ['Święto Myśliwych'],
    '11-04' => ['Dzień Taniego Wina'],
    '11-05' => ['Dzień Postaci z Bajek'],
    '11-07' => ['Światowy Dzień Feminizmu', 'Dzień Kotleta Schabowego'],
    '11-10' => ['Dzień Jeża'],
    '11-11' => ['Święto Niepodległości', 'Dzień Weteranów'],
    '11-12' => ['Światowy Dzień Zapalenia Płuc'],
    '11-13' => ['Międzynarodowy Dzień Niewidomych'],
    '11-14' => ['Dzień Seniora'],
    '11-16' => ['Dzień Tolerancji'],
    '11-17' => ['Dzień Studenta', 'Dzień bez Długów'],
    '11-19' => ['Dzień Toalet', 'Międzynarodowy Dzień Mężczyzn'],
    '11-20' => ['Dzień Praw Dziecka'],
    '11-21' => ['Dzień Podchorążego', 'Światowy Dzień Telewizji'],
    '11-22' => ['Dzień Kredki'],
    '11-23' => ['Dzień Licealisty'],
    '11-25' => ['Dzień Pluszowego Misia', 'Dzień bez Futra', 'Dzień Kolejarza'],
    '11-30' => ['Dzień Białych Skarpetek'],
    '12-01' => ['Światowy Dzień Walki z AIDS'],
    '12-03' => ['Międzynarodowy Dzień Osób Niepełnosprawnych'],
    '12-04' => ['Barbórka'],
    '12-05' => ['Międzynarodowy Dzień Wolontariusza'],
    '12-06' => ['Imieniny Mikołaja'],
    '12-07' => ['Międzynarodowy Dzień Lotnictwa Cywilnego'],
    '12-10' => ['Dzień Praw Człowieka'],
    '12-13' => ['Dzień Księgarza', 'Dzień Pamięci Ofiar Stanu Wojennego'],
    '12-17' => ['Dzień bez Przekleństw'],
    '12-19' => ['Dzień Emo'],
    '12-20' => ['Dzień Ryby'],
    '12-21' => ['Światowy Dzień Pozdrawiania Brunetek'],
    '12-23' => ['Światowy Dzień Snowboardu'],
    '12-24' => ['Wigilia'],
    '12-25' => ['Boże Narodzenie'],
    '12-27' => ['Dzień Odpoczynku po Świętach'],
    '12-30' => ['Dzień Serka Wiejskiego'],
    '12-31' => ['Sylwester', 'Dzień bez Bielizny'],
];

$dateKey = $date->format('m-d');
if (isset($fixedHolidays[$dateKey])) {
    $holidays = array_merge($holidays, $fixedHolidays[$dateKey]);
}

// Remove duplicates
$holidays = array_unique($holidays);

// Build response
if (count($holidays) === 0) {
    $selectedHoliday = 'Dzisiaj jest Twoje święto!';
} else {
    // Random selection per session
    $selectedHoliday = $holidays[array_rand($holidays)];
}

// Translate if needed
$translatedHoliday = translateHoliday($selectedHoliday, $translations, $lang);
$translatedAll = array_map(function($h) use ($translations, $lang) {
    return translateHoliday($h, $translations, $lang);
}, $holidays);

// Build display string based on language
if ($lang === 'en') {
    $display = " | Today: $translatedHoliday";
} else {
    $display = " | Dziś obchodzimy: $translatedHoliday";
}

echo json_encode([
    'date' => $dateInput,
    'lang' => $lang,
    'display' => $display,
    'holiday' => $translatedHoliday,
    'all_holidays' => $translatedAll,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
