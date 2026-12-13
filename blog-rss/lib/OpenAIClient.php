<?php

class OpenAIClient
{
    private string $apiKey;
    private string $model = 'gpt-4o-mini';
    private string $geoModel = 'gpt-5-mini';
    private Cache $cache;
    private Logger $logger;
    private string $geoCacheKey = 'trustedone-geo-v1';

    public function __construct(string $apiKey, Cache $cache, Logger $logger)
    {
        $this->apiKey = $apiKey;
        $this->cache = $cache;
        $this->logger = $logger;
    }

    public function translate(string $text, ?string $sourceLang = null): string
    {
        $text = trim($text);
        if ($text === '') {
            return $text;
        }

        $cacheKey = 'translate:' . md5($sourceLang . '|' . $text);
        $cached = $this->cache->get($cacheKey);
        if ($cached !== false) {
            return $cached;
        }

        $prompt = "Przetłumacz poniższy tekst na język polski. Zwróć tylko tłumaczenie, bez komentarzy.\nTekst: " . $text;
        if ($sourceLang) {
            $prompt = sprintf('Oryginalny język: %s. ', $sourceLang) . $prompt;
        }

        $response = $this->request([
            ['role' => 'system', 'content' => 'You are a professional Polish translator. Always return fluent Polish text.'],
            ['role' => 'user', 'content' => $prompt],
        ], 400);

        if ($response === null) {
            $this->logger->error('errors.log', 'OpenAI translate failed, returning original text.');
            return $text;
        }

        $translation = trim($response);
        $this->cache->set($cacheKey, $translation, 3600 * 24 * 7);
        return $translation;
    }

    public function summarize(string $content): string
    {
        $content = trim($content);
        if ($content === '') {
            return $content;
        }

        $content = mb_substr($content, 0, 2000);
        $response = $this->request([
            ['role' => 'system', 'content' => 'You are a news editor. Summarize the text in <= 500 characters of Polish language.'],
            ['role' => 'user', 'content' => $content],
        ], 300);

        return $response ? trim($response) : $content;
    }

    public function classifyGeo(array $payload): string
    {
        $titleOriginal = trim((string) ($payload['title_original'] ?? ''));
        $titlePl = trim((string) ($payload['title_pl'] ?? ''));
        $descriptionOriginal = trim((string) ($payload['description_original'] ?? ''));
        $descriptionPl = trim((string) ($payload['description_pl'] ?? ''));
        $source = trim((string) ($payload['source'] ?? ''));
        $regionHint = trim((string) ($payload['region'] ?? ''));
        $language = trim((string) ($payload['language'] ?? ''));

        $cacheKey = 'geo:' . md5(implode('|', [
            $titleOriginal,
            $titlePl,
            $descriptionOriginal,
            $descriptionPl,
            $source,
            $regionHint,
            $language,
        ]));

        $cached = $this->cache->get($cacheKey);
        if ($cached !== false) {
            return (string) $cached;
        }

        $input = $this->getGeoPromptPrefix()
            . "\n\nDATA:\n"
            . "Title_Original: {$titleOriginal}\n"
            . "Title_PL: {$titlePl}\n"
            . "Description_Original: {$descriptionOriginal}\n"
            . "Description_PL: {$descriptionPl}\n"
            . "Source: {$source}\n"
            . "Region_Hint: {$regionHint}\n"
            . "Language: {$language}\n";

        $response = $this->requestResponses($input, $this->geoModel, 8, $this->geoCacheKey);
        if ($response === null) {
            $this->logger->error('errors.log', 'OpenAI geo classification failed; falling back to region hint.');
            return '';
        }

        $label = $this->normalizeGeoLabel($response['text'] ?? '');
        if ($label === '') {
            $this->logger->error('errors.log', 'OpenAI geo classification returned invalid label: ' . ($response['text'] ?? ''));
            return '';
        }

        $this->cache->set($cacheKey, $label, 3600 * 24 * 30);

        $cachedTokens = $response['cached_tokens'] ?? null;
        if ($cachedTokens !== null) {
            $this->logger->info('process.log', sprintf('Geo cache tokens: %s', $cachedTokens));
        }

        return $label;
    }

    public function factCheck(string $title, string $content): bool
    {
        $content = mb_substr($content, 0, 500);
        $prompt = <<<TXT
Zadanie: sprawdź wiarygodność artykułu.
Tytuł: {$title}
Treść: {$content}
Odpowiedz wyłącznie "TAK" jeśli artykuł jest prawdopodobny i nie zawiera oczywistych fałszywych informacji. Odpowiedz "NIE" jeśli podejrzewasz fałsz, satyrę lub brak źródeł.
TXT;

        $response = $this->request([
            ['role' => 'system', 'content' => 'You are a fact-checking assistant answering strictly TAK or NIE.'],
            ['role' => 'user', 'content' => $prompt],
        ], 5);

        if ($response === null) {
            $this->logger->error('errors.log', 'OpenAI fact-check failed; defaulting to PASS.');
            return true;
        }

        return str_contains(mb_strtoupper($response), 'TAK');
    }

    private function request(array $messages, int $maxTokens = 500): ?string
    {
        $payload = [
            'model' => $this->model,
            'messages' => $messages,
            'temperature' => 0,
            'max_tokens' => $maxTokens,
        ];

        $options = [
            'http' => [
                'method' => 'POST',
                'header' => [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $this->apiKey,
                ],
                'content' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'ignore_errors' => true,
                'timeout' => 15,
            ],
        ];

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $context = stream_context_create($options);
            $response = @file_get_contents('https://api.openai.com/v1/chat/completions', false, $context);
            if ($response === false) {
                usleep((int) pow(2, $attempt) * 100000);
                continue;
            }

            $decoded = json_decode($response, true);
            if (isset($decoded['choices'][0]['message']['content'])) {
                return $decoded['choices'][0]['message']['content'];
            }

            $this->logger->error('errors.log', 'OpenAI response error: ' . json_encode($decoded));
            usleep((int) pow(2, $attempt) * 100000);
        }

        return null;
    }

    private function requestResponses(string $input, string $model, int $maxOutputTokens = 50, string $cacheKey = ''): ?array
    {
        $payload = [
            'model' => $model,
            'instructions' => $this->getGeoInstructions(),
            'input' => $input,
            'temperature' => 0,
            'max_output_tokens' => $maxOutputTokens,
            'prompt_cache_retention' => '24h',
        ];

        if ($cacheKey !== '') {
            $payload['prompt_cache_key'] = $cacheKey;
        }

        $options = [
            'http' => [
                'method' => 'POST',
                'header' => [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $this->apiKey,
                ],
                'content' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'ignore_errors' => true,
                'timeout' => 20,
            ],
        ];

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $context = stream_context_create($options);
            $response = @file_get_contents('https://api.openai.com/v1/responses', false, $context);
            if ($response === false) {
                usleep((int) pow(2, $attempt) * 100000);
                continue;
            }

            $decoded = json_decode($response, true);
            $text = $this->extractResponseText($decoded);
            if ($text !== '') {
                $cachedTokens = $decoded['usage']['prompt_tokens_details']['cached_tokens'] ?? null;
                return [
                    'text' => $text,
                    'cached_tokens' => $cachedTokens,
                ];
            }

            $this->logger->error('errors.log', 'OpenAI responses error: ' . json_encode($decoded));
            usleep((int) pow(2, $attempt) * 100000);
        }

        return null;
    }

    private function extractResponseText(array $decoded): string
    {
        if (isset($decoded['output_text']) && is_string($decoded['output_text'])) {
            return trim($decoded['output_text']);
        }

        if (!empty($decoded['output']) && is_array($decoded['output'])) {
            $chunks = [];
            foreach ($decoded['output'] as $block) {
                if (!isset($block['content']) || !is_array($block['content'])) {
                    continue;
                }
                foreach ($block['content'] as $content) {
                    if (($content['type'] ?? '') === 'output_text' && isset($content['text'])) {
                        $chunks[] = $content['text'];
                    }
                }
            }
            return trim(implode('', $chunks));
        }

        return '';
    }

    private function normalizeGeoLabel(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        $normalized = mb_strtolower($value);
        $normalized = preg_replace('/[^a-ząćęłńóśżź ]+/iu', '', $normalized);
        $normalized = trim(preg_replace('/\s+/', ' ', $normalized));

        $map = [
            'usa' => 'USA',
            'united states' => 'USA',
            'stany zjednoczone' => 'USA',
            'europa' => 'Europa',
            'europe' => 'Europa',
            'azja' => 'Azja',
            'asia' => 'Azja',
            'afryka' => 'Afryka',
            'africa' => 'Afryka',
            'ameryka polnocna' => 'Ameryka Północna',
            'north america' => 'Ameryka Północna',
            'ameryka połnocna' => 'Ameryka Północna',
            'ameryka poludniowa' => 'Ameryka Południowa',
            'south america' => 'Ameryka Południowa',
            'ameryka południowa' => 'Ameryka Południowa',
            'oceania' => 'Oceania',
            'global' => 'Global',
            'world' => 'Global',
        ];

        return $map[$normalized] ?? '';
    }

    private function getGeoInstructions(): string
    {
        return 'You classify a news item into exactly one geographic region. Output only the label, no extra text.';
    }

    private function getGeoPromptPrefix(): string
    {
        static $prefix = null;
        if ($prefix !== null) {
            return $prefix;
        }

        $prefix = <<<TXT
SYSTEM: You are a precise geo-classifier for world news.
TASK: Choose exactly one region label from this fixed set:
USA | Europa | Azja | Afryka | Ameryka Północna | Ameryka Południowa | Oceania | Global

RULES:
1) Output exactly one label from the set above.
2) Output only the label, no punctuation, no explanation.
3) Prefer strong geographic evidence from the title/description.
4) If multiple regions appear, pick the most central to the event.
5) If the content is truly worldwide without a clear region, use Global.
6) If Region_Hint is present, treat it as a hint only, not as truth.

DEFINITIONS:
USA = United States of America; references to states, US federal institutions, US cities, US politics, US companies.
Europa = countries in Europe and EU-related institutions or pan-European events.
Azja = East, South, Southeast, Central, and Western Asia including Middle East.
Afryka = African continent, North, West, East, Central, and Southern Africa.
Ameryka Północna = Canada, Mexico, Central America, Caribbean (excluding USA).
Ameryka Południowa = South America and related countries.
Oceania = Australia, New Zealand, Pacific Islands.
Global = not tied to a specific region.

COUNTRY SETS (non-exhaustive examples):
Europa: Poland, Germany, France, Italy, Spain, UK, Ireland, Sweden, Norway, Finland, Denmark, Netherlands, Belgium, Austria, Switzerland, Czechia, Slovakia, Hungary, Romania, Bulgaria, Greece, Portugal, Ukraine, Russia, Serbia, Croatia, Slovenia, Lithuania, Latvia, Estonia, Iceland, Malta, Cyprus.
Azja: China, Japan, Korea, India, Pakistan, Bangladesh, Nepal, Sri Lanka, Indonesia, Malaysia, Singapore, Thailand, Vietnam, Philippines, Myanmar, Cambodia, Laos, Mongolia, Kazakhstan, Uzbekistan, Iran, Iraq, Turkey, Israel, Saudi Arabia, UAE, Qatar.
Afryka: South Africa, Egypt, Morocco, Algeria, Tunisia, Nigeria, Kenya, Ethiopia, Ghana, Tanzania, Uganda, Rwanda, Senegal, Sudan, Libya, Angola, Congo.
Ameryka Północna: Canada, Mexico, Guatemala, Honduras, Panama, Cuba, Jamaica, Dominican Republic, Haiti.
Ameryka Południowa: Brazil, Argentina, Chile, Peru, Colombia, Uruguay, Paraguay, Bolivia, Ecuador, Venezuela.
Oceania: Australia, New Zealand, Fiji, Papua New Guinea, Samoa, Tonga, Vanuatu, Solomon Islands.
USA: California, Texas, Florida, New York, Washington DC, White House, Congress, Pentagon, Wall Street, Silicon Valley.

EXTENDED REFERENCE (keep constant for caching):
Europa: Albania, Andorra, Austria, Belgium, Bosnia, Bulgaria, Croatia, Cyprus, Czech Republic, Denmark, Estonia, Finland, France, Germany, Greece, Hungary, Iceland, Ireland, Italy, Kosovo, Latvia, Liechtenstein, Lithuania, Luxembourg, Malta, Moldova, Monaco, Montenegro, Netherlands, North Macedonia, Norway, Poland, Portugal, Romania, San Marino, Serbia, Slovakia, Slovenia, Spain, Sweden, Switzerland, Ukraine, United Kingdom, Vatican City.
Europa (cities): London, Paris, Berlin, Madrid, Rome, Milan, Warsaw, Krakow, Prague, Vienna, Budapest, Bucharest, Sofia, Athens, Dublin, Lisbon, Helsinki, Stockholm, Oslo, Copenhagen, Zurich, Geneva, Brussels, Amsterdam, Rotterdam, Barcelona, Munich, Hamburg, Frankfurt.
USA (states): Alabama, Alaska, Arizona, Arkansas, California, Colorado, Connecticut, Delaware, Florida, Georgia, Hawaii, Idaho, Illinois, Indiana, Iowa, Kansas, Kentucky, Louisiana, Maine, Maryland, Massachusetts, Michigan, Minnesota, Mississippi, Missouri, Montana, Nebraska, Nevada, New Hampshire, New Jersey, New Mexico, New York, North Carolina, North Dakota, Ohio, Oklahoma, Oregon, Pennsylvania, Rhode Island, South Carolina, South Dakota, Tennessee, Texas, Utah, Vermont, Virginia, Washington, West Virginia, Wisconsin, Wyoming.
USA (cities): New York, Los Angeles, Chicago, Houston, Phoenix, Philadelphia, San Antonio, San Diego, Dallas, San Jose, Austin, Jacksonville, Fort Worth, Columbus, Charlotte, San Francisco, Seattle, Denver, Boston, Washington DC, Miami, Atlanta.
Ameryka Północna: Canada, Mexico, Belize, Costa Rica, El Salvador, Guatemala, Honduras, Nicaragua, Panama, Antigua and Barbuda, Bahamas, Barbados, Cuba, Dominica, Dominican Republic, Grenada, Haiti, Jamaica, Saint Kitts and Nevis, Saint Lucia, Saint Vincent and the Grenadines, Trinidad and Tobago.
Ameryka Południowa: Argentina, Bolivia, Brazil, Chile, Colombia, Ecuador, Guyana, Paraguay, Peru, Suriname, Uruguay, Venezuela, French Guiana.
Afryka: Algeria, Angola, Benin, Botswana, Burkina Faso, Burundi, Cabo Verde, Cameroon, Central African Republic, Chad, Comoros, Congo, DR Congo, Djibouti, Egypt, Equatorial Guinea, Eritrea, Eswatini, Ethiopia, Gabon, Gambia, Ghana, Guinea, Guinea-Bissau, Ivory Coast, Kenya, Lesotho, Liberia, Libya, Madagascar, Malawi, Mali, Mauritania, Mauritius, Morocco, Mozambique, Namibia, Niger, Nigeria, Rwanda, Sao Tome, Senegal, Seychelles, Sierra Leone, Somalia, South Africa, South Sudan, Sudan, Tanzania, Togo, Tunisia, Uganda, Zambia, Zimbabwe.
Azja: Afghanistan, Armenia, Azerbaijan, Bahrain, Bangladesh, Bhutan, Brunei, Cambodia, China, Georgia, India, Indonesia, Iran, Iraq, Israel, Japan, Jordan, Kazakhstan, Kuwait, Kyrgyzstan, Laos, Lebanon, Malaysia, Maldives, Mongolia, Myanmar, Nepal, North Korea, Oman, Pakistan, Palestine, Philippines, Qatar, Saudi Arabia, Singapore, South Korea, Sri Lanka, Syria, Taiwan, Tajikistan, Thailand, Timor-Leste, Turkey, Turkmenistan, UAE, Uzbekistan, Vietnam, Yemen.
Oceania: Australia, New Zealand, Fiji, Kiribati, Marshall Islands, Micronesia, Nauru, Palau, Papua New Guinea, Samoa, Solomon Islands, Tonga, Tuvalu, Vanuatu.

ADDITIONAL EXAMPLES:
Input: Title_Original: "Venezuela oil tanker seized by US"
Output: Ameryka Południowa
Input: Title_Original: "Mexico's president announces new reforms"
Output: Ameryka Północna
Input: Title_Original: "Brazil election results spark protests"
Output: Ameryka Południowa
Input: Title_Original: "Nigeria launches new energy program"
Output: Afryka
Input: Title_Original: "UK inflation drops in November"
Output: Europa
Input: Title_Original: "South Korea unveils new chip export rules"
Output: Azja
Input: Title_Original: "New Zealand cyclone warnings issued"
Output: Oceania
Input: Title_Original: "World markets react to global rate cuts"
Output: Global

POLISH NAME HINTS (constant reference):
Europa: Polska, Niemcy, Francja, Włochy, Hiszpania, Wielka Brytania, Irlandia, Szwecja, Norwegia, Finlandia, Dania, Holandia, Belgia, Austria, Szwajcaria, Czechy, Słowacja, Węgry, Rumunia, Bułgaria, Grecja, Portugalia, Ukraina, Rosja, Serbia, Chorwacja, Słowenia, Litwa, Łotwa, Estonia, Islandia, Malta, Cypr.
Azja: Chiny, Japonia, Korea, Indie, Pakistan, Bangladesz, Nepal, Sri Lanka, Indonezja, Malezja, Singapur, Tajlandia, Wietnam, Filipiny, Mjanma, Kambodża, Laos, Mongolia, Kazachstan, Uzbekistan, Iran, Irak, Turcja, Izrael, Arabia Saudyjska, ZEA, Katar.
Afryka: RPA, Egipt, Maroko, Algieria, Tunezja, Nigeria, Kenia, Etiopia, Ghana, Tanzania, Uganda, Rwanda, Senegal, Sudan, Libia, Angola, Kongo.
Ameryka Północna: Kanada, Meksyk, Gwatemala, Honduras, Panama, Kuba, Jamajka, Dominikana, Haiti.
Ameryka Południowa: Brazylia, Argentyna, Chile, Peru, Kolumbia, Urugwaj, Paragwaj, Boliwia, Ekwador, Wenezuela.
Oceania: Australia, Nowa Zelandia, Fidżi, Papua-Nowa Gwinea, Samoa, Tonga, Vanuatu, Wyspy Salomona.

FORMAT EXAMPLES (follow output rule exactly):
Input: Title_Original: "US seizes second oil tanker off Venezuela's coast"
Output: Ameryka Południowa

Input: Title_Original: "Gunmen kill nine in South Africa tavern attack"
Output: Afryka

Input: Title_Original: "Japan issues new AI chip regulations"
Output: Azja

Input: Title_Original: "Canada wildfire smoke disrupts flights"
Output: Ameryka Północna

Input: Title_Original: "EU Parliament approves new climate rules"
Output: Europa

Input: Title_Original: "Australia launches Pacific aid program"
Output: Oceania

Input: Title_Original: "World markets react to global rate cuts"
Output: Global

NOTE:
The prompt prefix above is constant. The variable data will appear after the DATA block.
TXT;

        return $prefix;
    }
}
