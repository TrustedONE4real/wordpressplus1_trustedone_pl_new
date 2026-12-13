# trustedone.pl, nowa wersja

Repozytorium z własnym kodem strony trustedone.pl (WordPress). Punkt wyjścia: kopia plików z serwera z 13 grudnia 2026.

## Co jest w repo

- `wp-content/themes/kadence-child/` – motyw potomny Kadence: strona główna, nagłówek i stopka, aktualności, chmury trendów, logowanie do LABS.
- `cloud/` – chmury trendów (`chmura1`: NewsAPI, `chmura2`: Google Trends) i generator podsumowań.
- `blog-rss/` – pobieranie i przetwarzanie artykułów z RSS.
- `labs/trustedswieto/` – aplikacja LABS.
- Skrypty pomocnicze w katalogu głównym (`migrate-content.php`, `fix-post-dates.php` itd.) oraz `.htaccess` i `robots.txt`.

## Czego nie ma w repo

- Rdzeń WordPressa, motyw nadrzędny Kadence, wtyczki, `wp-content/uploads`, cache, logi i dane generowane (`data/`).
- Motyw Ipsum (domyślny motyw z WordPress.org, bez zmian).
- Sekrety: `wp-config.php`, `.env*`, `trustedone-secrets.php`, `blog-rss/config/credentials.php`, `cloud/chmura1/config/newsapi.json`. Pliki `cloud/*/config/openai.json` są w repo bez klucza.
- `phpinfo.php`.

## Klucze i hasła

Kod czyta klucze w tej kolejności:

1. zmienna środowiskowa (`OPENAI_API_KEY`, `NEWSAPI_KEY`, `LABS_SMTP_PASS`);
2. plik `trustedone-secrets.php` w katalogu głównym strony (wzór: `trustedone-secrets.example.php`), czytany przez `trustedone-secrets-loader.php`;
3. pliki, które już są na serwerze: `cloud/.env-api-key` (OpenAI), `cloud/chmura1/config/newsapi.json` (NewsAPI), `blog-rss/config/credentials.php` (RSS, Pexels).

Pliki z punktów 2 i 3 nie są w repozytorium i wgranie plików z repo ich nie nadpisuje, więc crony działają dalej bez zmian. Pliki `.htaccess` w `cloud/` i `blog-rss/config/` blokują dostęp do nich z przeglądarki.

Wyjątek: hasło SMTP dla LABS (`labs-auth.php`) było wpisane w kodzie. Nowa wersja czyta je z punktu 1 lub 2.
