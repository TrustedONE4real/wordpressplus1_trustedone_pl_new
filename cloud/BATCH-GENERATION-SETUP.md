# Batch Summary Generation Setup

## Overview

System generates AI-powered trend descriptions **in batch every 2 hours** instead of on every page view, reducing costs by ~99%.

**Cost:** ~$0.01/day (12 requests/day) vs $2/day with live generation

**Data Flow:**
```
Cron (every 2h) → cron-summary-generator.php → OpenAI API (gpt-4.1-mini)
    → summary-cache.json → Frontend (zero cost)
```

---

## Files Involved

| File | Purpose | Status |
|------|---------|--------|
| `cron-summary-generator.php` | **NEW** - Batch generator script | ✅ Ready |
| `data/summary-cache.json` | **NEW** - Cached descriptions | ✅ Ready |
| `assets/js/trendy-preview.js` | **MODIFIED** - Reads from cache | ✅ Ready |
| `config/openai.json` | Config with API key reference | ✅ Ready |

---

## Setup Instructions

### Step 1: Verify Files Uploaded

Check that these files are in DEPLOY-STAGING/ (ready for upload):

```
DEPLOY-STAGING/
├── cloud/
│   ├── cron-summary-generator.php          ← NEW
│   ├── data/summary-cache.json             ← NEW (with sample data)
│   ├── config/openai.json                  ← Config
│   ├── services/TrendSummaryValidator.php  ← Modified
│   ├── prompts/trend-summary.txt           ← Modified (humanized prompt)
│   └── .htaccess                           ← Modified (allows JSON)
└── wp-content/themes/kadence-child/
    ├── assets/js/trendy-preview.js         ← Modified (reads cache)
    ├── style.css                           ← Modified (styling)
    └── front-page.php                      ← Modified (section order)
```

### Step 2: Upload to Staging via FileZilla

Files to upload (in this order):
1. `cloud/cron-summary-generator.php`
2. `cloud/data/summary-cache.json`
3. `cloud/config/openai.json`
4. `cloud/services/TrendSummaryValidator.php`
5. `cloud/prompts/trend-summary.txt`
6. `cloud/.htaccess`
7. `wp-content/themes/kadence-child/assets/js/trendy-preview.js`
8. `wp-content/themes/kadence-child/style.css`
9. `wp-content/themes/kadence-child/front-page.php`

**Remote destination:** `/var/www/staging.trustedone.pl/` (preserves folder structure)

### Step 3: Add to Existing Cron

Your cron at `/home/bartosz.lewicki/public_html/staging/cron.php` already runs every 2 hours and calls:
- `cloud/chmura1/cron.php` (NewsAPI)
- `cloud/chmura2/cron.php` (Google Trends)

**Add this line after the existing exec() calls:**

```php
// Batch generate trend summaries (for both chmura1 + chmura2)
exec('php83-cli ' . __DIR__ . '/public_html/staging/cloud/cron-summary-generator.php >> ' . __DIR__ . '/public_html/staging/cloud/logs/summary-generator.log 2>&1');
```

**Full updated cron.php should look like:**

```php
<?php
// CRON dla obu chmur
$currentHour = (int)date('H');

// Uruchom tylko o parzystych godzinach (0, 2, 4, 6, 8, 10...)
if ($currentHour % 2 !== 0) {
    exit(0);
}

putenv('OPENAI_API_KEY=sk-proj-...');  // Your existing key
putenv('NEWSAPI_KEY=...');  // Your existing key

// Chmura1 (NewsAPI) - co 2h
exec('php83-cli ' . __DIR__ . '/public_html/staging/cloud/chmura1/cron.php >> ' . __DIR__ . '/public_html/staging/cloud/chmura1/logs/cron.log 2>&1');

// Chmura2 (Google Trends) - co 2h
exec('php83-cli ' . __DIR__ . '/public_html/staging/cloud/chmura2/cron.php >> ' . __DIR__ . '/public_html/staging/cloud/chmura2/logs/cron.log 2>&1');

// Batch generate trend summaries (NEW) - co 2h
exec('php83-cli ' . __DIR__ . '/public_html/staging/cloud/cron-summary-generator.php >> ' . __DIR__ . '/public_html/staging/cloud/logs/summary-generator.log 2>&1');

exit(0);
```

### Step 4: Verify Cron Logs

After 2 hours, check if batch generation ran:

```bash
ssh you@home.pl
tail -50 /home/bartosz.lewicki/public_html/staging/cloud/logs/summary-generator.log
```

Expected output:
```
[2025-11-04 16:00:01] Starting batch summary generation...
[2025-11-04 16:00:02] Fetching Chmura1 trends...
[2025-11-04 16:00:05] Generating Chmura1 summary via GPT...
[2025-11-04 16:00:08] ✓ Chmura1 summary generated: 412 chars
[2025-11-04 16:00:09] Fetching Chmura2 trends...
[2025-11-04 16:00:12] Generating Chmura2 summary via GPT...
[2025-11-04 16:00:15] ✓ Chmura2 summary generated: 389 chars
[2025-11-04 16:00:16] ✓ Cache saved to summary-cache.json
[2025-11-04 16:00:16] Batch generation complete
```

### Step 5: Test on Staging

1. Visit http://staging.trustedone.pl
2. Scroll to Trendy section
3. You should see:
   - Trend descriptions (from cache)
   - Timestamp showing when cache was last updated: "Opisy aktualizowane: 2h temu"
4. Open DevTools (F12) → Network tab
5. You should **NOT** see request to `/cloud/summary-review.php` (no live API calls)
6. Check `/cloud/data/summary-cache.json` is accessible (should show cached descriptions)

---

## How It Works

### Batch Generation (Cron - Every 2 Hours)

1. **Cron triggers** `cron-summary-generator.php`
2. **Fetches trends** from both Chmura1 + Chmura2 APIs
3. **For each source:**
   - Extracts top 24 topics
   - Calls OpenAI gpt-4.1-mini with humanized prompt
   - Receives improved summary text
4. **Saves to cache:**
   ```json
   {
     "timestamp": "2025-11-04T14:00:00Z",
     "chmura1": "Polska dzisiaj rozmawia...",
     "chmura2": "W wyszukiwaniach..."
   }
   ```

### Frontend Display (Page Load - Zero Cost)

1. **Page loads** on staging.trustedone.pl
2. **JavaScript** (`trendy-preview.js`) fetches `/cloud/data/summary-cache.json`
3. **Calculates time** since last update (2h temu, 5m temu, etc.)
4. **Displays:**
   - Cached summary text (professional, humanized)
   - Timestamp (how old the cache is)
5. **No API calls** to OpenAI on page view

---

## Monitoring

### Check Cache File

```bash
ssh you@home.pl
cat /var/www/staging.trustedone.pl/cloud/data/summary-cache.json | jq .
```

Expected response:
```json
{
  "timestamp": "2025-11-04T14:00:00Z",
  "chmura1": "Polska dzisiaj...",
  "chmura2": "W wyszukiwaniach..."
}
```

### Check Cron Logs

```bash
tail -100 /var/www/staging.trustedone.pl/cloud/logs/summary-generator.log | grep -E "✓|ERROR|Generating"
```

### Check OpenAI Usage

Log into https://platform.openai.com/account/usage/overview

Expected monthly usage:
- 24 API calls/day
- ~14,000 tokens/day
- ~$0.30/month (very cheap!)

---

## Troubleshooting

### Issue: Cache doesn't update

**Check:**
1. Is cron running? Check `/var/log/apache2/error.log` for PHP errors
2. Is OPENAI_API_KEY set?
   ```bash
   ssh you@home.pl
   echo $OPENAI_API_KEY  # Should show sk-proj-...
   ```
3. Is cache file writable?
   ```bash
   ls -la /var/www/staging.trustedone.pl/cloud/data/summary-cache.json
   # Should be 644 or 664 permissions
   ```

### Issue: Cache file doesn't exist

**Create it manually:**
```bash
ssh you@home.pl
cd /var/www/staging.trustedone.pl/cloud/data
cat > summary-cache.json << 'EOF'
{"timestamp":"2025-11-04T14:00:00Z","chmura1":"Ładujemy...","chmura2":"Ładujemy..."}
EOF
chmod 644 summary-cache.json
```

### Issue: OpenAI API errors in logs

**Check:**
1. Is API key valid? Try calling API manually:
   ```bash
   curl -s https://api.openai.com/v1/models \
     -H "Authorization: Bearer sk-proj-..." | jq . | head
   ```
2. Do you have account credits? Check OpenAI dashboard
3. Is the prompt file readable?
   ```bash
   cat /var/www/staging.trustedone.pl/cloud/prompts/trend-summary.txt
   ```

---

## Rollback

If batch generation causes issues, you can disable it:

**Option 1: Comment out in cron**
```php
// Batch generate trend summaries
// exec('php83-cli ' . __DIR__ . '/public_html/staging/cloud/cron-summary-generator.php ...');
```

**Option 2: Delete cache file** (frontend will use raw summaries)
```bash
rm /var/www/staging.trustedone.pl/cloud/data/summary-cache.json
```

---

## Next Steps

1. ✅ Upload 9 files to staging
2. ✅ Update cron.php to include batch generator
3. ✅ Wait 2 hours or manually trigger cron for testing
4. ✅ Verify cache is generated and frontend displays it
5. ✅ Monitor logs for errors
6. ✅ Check OpenAI usage (should be minimal)

---

## Questions?

Check logs at:
- `/var/www/staging.trustedone.pl/cloud/logs/summary-generator.log` (batch generation)
- `/var/log/apache2/error.log` (PHP errors)
- Browser DevTools F12 → Network tab (frontend requests)
