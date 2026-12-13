CHMURA1 (NewsAPI) DEPLOYMENT INSTRUCTIONS
=========================================

Target: NAS Synology /volume1/Web/cloud/chmura1/
Date:   2025-10-28

---

SFTP UPLOAD
-----------

Upload całego folderu "chmura1" do NAS:

   Local:  JOB/cloud/chmura1/
   Remote: /volume1/Web/cloud/chmura1/

Struktura na serwerze:
   /volume1/Web/cloud/chmura1/
   ├── api.php
   ├── pipeline.php
   ├── cron.php
   ├── config/ (categories.json, openai.json)
   ├── services/ (NewsIngestionService, AIProcessor, CanonicalMapper)
   ├── prompts/ (8 kategorii + post-process.txt)
   ├── data/ (pusty, zostanie wypełniony przez CRON)
   └── logs/ (pusty)

---

PERMISSIONS (SSH do NAS)
------------------------

chmod 755 /volume1/Web/cloud/chmura1/data/
chmod 755 /volume1/Web/cloud/chmura1/data/cache/
chmod 755 /volume1/Web/cloud/chmura1/logs/
chown -R http:http /volume1/Web/cloud/chmura1/data/
chown -R http:http /volume1/Web/cloud/chmura1/logs/

---

ENV VARIABLES (już skonfigurowane)
-----------------------------------

Sprawdzić /volume1/cloud-config/.env.local:

   NEWSAPI_KEY=xxx                    ✅
   OPENAI_API_KEY=xxx                 ✅
   OPENAI_MODEL=gpt-4o-mini           ✅
   NEWSAPI_FROM_HOURS=72              ✅
   NEWSAPI_PAGE_SIZE=12               ✅

---

MANUAL TEST PIPELINE
--------------------

1. SSH do NAS:
   ssh admin@NAS_IP

2. Załadować env:
   export $(cat /volume1/cloud-config/.env.local | xargs)

3. Test pipeline:
   cd /volume1/Web/cloud/chmura1
   php pipeline.php

4. Sprawdzić output:
   tail -100 logs/pipeline.log
   tail -50 logs/errors.log
   ls -la data/

   Powinny być:
   - data/latest.json (rozmiar >2KB)
   - data/canonical_topics.json
   - data/cache/newsapi_*.json (8 plików)

---

CRON CONFIGURATION (Synology Task Scheduler)
---------------------------------------------

Control Panel → Task Scheduler → Create → User-defined script

   Task: Chmura1 NewsAPI Pipeline
   User: http (WAŻNE!)
   Schedule: Daily, every 12 hours (00:00, 12:00)

   Script:
   -------
   export $(cat /volume1/cloud-config/.env.local | xargs)
   php /volume1/Web/cloud/chmura1/cron.php >> /volume1/Web/cloud/chmura1/logs/cron.log 2>&1

Test manualny:
   sudo -u http bash -c "export $(cat /volume1/cloud-config/.env.local | xargs) && php /volume1/Web/cloud/chmura1/cron.php"

---

API ENDPOINT TEST
-----------------

curl http://NAS_IP/cloud/chmura1/api.php | jq .

Oczekiwany output:
{
  "generatedAt": "2025-10-28 14:00:00",
  "categories": {
    "biezace": {
      "topics": [...],
      "articlesCount": 10
    }
  }
}

---

MONITORING
----------

Codziennie sprawdzać:

   tail -50 /volume1/Web/cloud/chmura1/logs/cron.log
   tail -20 /volume1/Web/cloud/chmura1/logs/errors.log

   stat /volume1/Web/cloud/chmura1/data/latest.json
   # Modified: powinno być <13h ago

---

ROLLBACK
--------

Jeśli coś nie działa:

   # Disable CRON:
   Task Scheduler → Disable "Chmura1 NewsAPI Pipeline"

   # Sprawdzić logi:
   tail -100 /volume1/Web/cloud/chmura1/logs/errors.log

---

FULL DOCUMENTATION: docs/CHMURA1-DEPLOYMENT-NAS.md

Prepared: 2025-10-28 by Claude + Codex
Target:   NAS /volume1/Web/cloud/chmura1/
