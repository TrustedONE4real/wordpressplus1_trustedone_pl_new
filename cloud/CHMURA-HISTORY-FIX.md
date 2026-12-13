# Chmura Trendów – Plan naprawy historii (10 haseł)

## 1. Problemy zaobserwowane

1. **Lista trendów jest resetowana przy każdym przebiegu** – summary opisuje te same tematy raz jako „historyczne”, a chwilę później jako „nowe”, bo pipeline nadpisuje `data/latest.json` świeżą listą zamiast aktualizować kanony.
2. **Brak gwarancji 10 haseł** – choć `HistoryService` ma logikę 10-elementowego okna, serwer WordPress pokazuje czasem mniej (znika połączenie z `keyword_history.json` albo dane są starsze niż limit 48 h).
3. **Statusy (new/rising/stable/historical) nie są spójne** – summary dostaje sprzeczne sygnały, bo w backendzie mixowane są aktualne i historyczne rekordy bez wyraźnego oznaczenia.
4. **Cron (`DEPLOY-STAGING/cron-hourly.php`) uruchamia pipeline co 2 h** – to poprawne, ale jeśli pipeline nie utrzymuje historii, co dwa godziny front widzi nowy zestaw.

## 2. Gdzie znajdują się backendy

- **Chmura1 (NewsAPI)** – `/public_html/staging/cloud/chmura1/` (pliki `cron.php`, `pipeline.php`, `data/latest.json`, `data/canonical_topics.json`, `data/keyword_history.json`).
- **Chmura2 (Google Trends)** – `/public_html/staging/cloud/chmura2/` (analogiczna struktura).
- Pipeline jest wywoływany przez `cron-hourly.php` (w katalogu głównym home.pl), który przełącza się na `php83-cli`.

## 3. Plan działania

1. **Zweryfikować pliki historii na serwerze**
   - Sprawdzić `cloud/chmura1/data/keyword_history.json` oraz `cloud/chmura2/data/keyword_history.json`: czy zawierają dane z ostatnich 48 h i czy mają >10 rekordów.
   - Jeśli pliki są puste/nie powstają, sprawdzić uprawnienia katalogu `data/`.

2. **Zdiagnozować pipeline**
   - Uruchomić ręcznie `php83-cli pipeline.php` dla chmura1 i chmura2 i przejrzeć logi (`logs/pipeline.log`, `logs/history.log`), aby zobaczyć, czy `HistoryService->mergeWithHistory()` zwraca 10 pozycji.
   - Jeśli pipeline ma mniej danych wejściowych (np. NewsAPI zwraca 3 artykuły), zwiększyć `fallback_ttl` lub liczbę artykułów (np. `page_size`), aby mieć czym uzupełniać historię.

3. **Wymusić stałe 10 wpisów**
   - W `HistoryService::mergeWithHistory()` dodać kontrolę: jeśli po złączeniu nadal jest <10 haseł, dopisz ostatnie znane trendy z `canonical_topics.json`.
   - Upewnić się, że `canonical_topics.json` zawiera `canonical_id`, `first_seen`, `status`. W razie potrzeby zmerge'ować z `keyword_history`.

4. **Statusy i summary**
   - Po stronie backendu ustawiać status przy każdym wpisie (`new`, `rising`, `stable`, `historical`) zgodnie z ruchem wartości (porównanie `value` sprzed 2h vs teraz).
   - Dzięki temu summary (prompt) otrzyma spójne oznaczenia i nie będzie mieszać „historyczne” z „nowe”.

5. **Test końcowy**
   - Po wdrożeniu uruchomić `cron.php` ręcznie, sprawdzić `data/latest.json` (powinno mieć „categories -> … -> topics” = 10).  
   - Zweryfikować `keyword_history.json` – czy jest uzupełniany i trzyma dane z ostatnich 7 dni.  
   - Sprawdzić stronę /chmura i /chmura2 (React) – czy pokazują 10 elementów oraz statusy kolorów.

## 4. Notatki operacyjne

- **Cron** – działa co 2h, więc każda poprawka pipeline'u jest widoczna dopiero po kolejnym przebiegu lub ręcznym uruchomieniu `cron.php`.
- **Klucze** – `OPENAI_API_KEY` oraz `NEWSAPI_KEY` są ustawione przez `putenv()` w `cron-hourly.php`. Zmiany w `.env` trzeba powielić tam.
- **Logi** – najwięcej informacji jest w:
  - `/cloud/chmura1/logs/pipeline.log`
  - `/cloud/chmura1/logs/history.log`
  - `/cloud/chmura2/logs/pipeline.log`
  - `/cloud/chmura2/logs/history.log`

> **Status (2025-11-09):**  
> - Chmura1: wszystkie kroki wdrożone – pipeline ma dedup+historię, `latest.json` pokazuje 10 trendów, cron działa.  
> - Chmura2: pipeline z deduplikacją/historią wdrożony (wymaga kilku przebiegów, by historia się zapełniła); cron uruchamia poprawnie, summary pobiera dane z POPRAWIONYCH promptów.  
> - Kolejne przebiegi (ręczne lub cron co 2 h) zapewnią pełne 10 haseł per kategoria, gdy `keyword_history.json` zbierze nowe wpisy.

Po realizacji powyższych punktów ponownie uruchomić pipeline i sprawdzić, że summary generuje spójne opisy (korzystając z poprawionych promptów).
