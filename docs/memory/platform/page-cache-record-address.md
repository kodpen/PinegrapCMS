---
name: page-cache-record-address
description: Page cache on a news site: a session that holds only an unsent form's CAPTCHA stays anonymous, and a record's ?r= address is kept like a pretty one; what is refused and what still waits
module: page_cache
---

## Does looking at a page with a form end the cache for the visit?
- No. Drawing a form's CAPTCHA leaves its question in the session; a session that holds nothing else stays anonymous, so the other pages come from the cache.

## Is an article at `?r=` kept?
- Yes, when `r` is the address's only parameter and the page shows that record to everybody.

Related: docs/memory/platform/page-cache-gate.md, docs/memory/platform/page-file-cache.md
