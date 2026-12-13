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
- Sekrety: `wp-config.php`, `.env*`, `blog-rss/config/credentials.php`, klucze w `cloud/*/config/openai.json` i `newsapi.json`. W repo są tylko pliki `*.example.json` i `credentials.php.template`.
- `phpinfo.php`.

## Konfiguracja na serwerze

- Klucze API: skopiuj `*.example.json` do pliku bez `.example` i wpisz klucz.
- Hasło SMTP dla LABS (`labs-auth.php`) jest czytane ze zmiennej środowiskowej `LABS_SMTP_PASS`. W kopii z serwera było wpisane na stałe w kodzie.
