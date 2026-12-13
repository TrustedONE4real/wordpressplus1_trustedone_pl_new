# TrustedOne RSS Backend

Backend wykonywany w czystym PHP dla sekcji short-news na `/aktualnosci/`.  
Pipeline: `fetch-rss.php` → `process-articles.php` → `data/latest.json` → WordPress template.

## Struktura
```
blog-rss/
├── config/                # źródła RSS + blacklisty + kredencjały
├── data/
│   ├── cache/            # pliki cache (feeds, tłumaczenia, Pexels)
│   ├── feeds-raw.json    # wynik fetch-rss.php
│   └── latest.json       # wynik process-articles.php
├── lib/                  # klasy Cache/Logger/RSSFetcher/... itd.
├── logs/                 # fetch.log, process.log, fact-check.log, errors.log
├── fetch-rss.php         # cron step 1 – pobiera 100 feedów
├── process-articles.php  # cron step 2 – wybiera TOP15, fact-check, tłumaczy
├── dashboard.php         # podgląd stanu systemu
└── README.md
```

## Wymagania
- PHP 8.0+
- Rozszerzenia: `simplexml`, `json`, `curl` (lub `allow_url_fopen`)
- Klucze API: OpenAI (GPT-4o-mini), Pexels. Uzupełnij `config/credentials.php` (plik jest lokalny, niecommitowany).

## Uruchamianie lokalne
```bash
cd blog-rss/
php fetch-rss.php        # pobiera i zapisuje data/feeds-raw.json
php process-articles.php # generuje data/latest.json i logi
php -S localhost:8080 dashboard.php  # podgląd (tymczasowo)
```

## Cron (home.pl)
Fragment do dopięcia w `cron-hourly.php` (co 2h):
```php
exec('php83-cli /home/.../blog-rss/fetch-rss.php');
exec('php83-cli /home/.../blog-rss/process-articles.php');
```
Logi z cronów trafiają do `logs/cron.log` (patrz brief nr 4).

## latest.json – format
```json
{
  "updated": "2025-11-11T18:30:00+01:00",
  "top_picks": [
    {
      "title": "Tytuł PL",
      "title_original": "Original Title",
      "content": "Opis <=500 znaków",
      "image": "https://...",
      "photographer": "",
      "source": "TechCrunch",
      "link": "https://...",
      "pubDate": "2025-11-11T10:00:00Z",
      "geo": "Afryka",
      "category": "ai"
    }
  ],
  "categories": {
    "ai": {
      "name": "AI & Technologie",
      "icon": "🤖",
      "news": [ { ... max 4 wpisy ... } ]
    },
    "esg": { ... },
    "biznes": { ... },
    "polityka": { ... },
    "sport": { ... },
    "rozrywka": { ... },
    "celebryci": { ... },
    "nauka": { ... }
  }
}
```
Front‑end (`page-aktualnosci.php`) wczytuje ten plik i zasila układ „F” (top hero + short newsy per kategoria).

## Testy
- `php fetch-rss.php` powinno zakończyć się statusem ✅ i zapisać logi w `logs/fetch.log`.
- `php process-articles.php` musi wygenerować `data/latest.json`, uaktualnić `logs/process.log` i `fact-check.log`.
- Dashboard (`dashboard.php`) pozwala szybko ocenić ilość top picks + ostatnie logi.
