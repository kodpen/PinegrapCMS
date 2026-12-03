---
name: privacy-request-words
description: The words of a privacy request on the Privacy centre (PC2): one Turkish word, "başvuru"; the English texts of its own, "Data requests" and "The request", beside the shared "Requests"
module: privacy_requests
---

## Which words does the request box use?
- Turkish has one word for a privacy request on this screen, "başvuru" (KVKK's): segment "Başvurular", tab "Başvuru", "Başvuru ekle", "Herkese açık başvuru formu", "Başvuran", the steps' lines (PC2; before, "İstek", "Talep" and "Başvuru" stood side by side).
- The shared English texts keep their other meaning ("Requests" is the bell's and Cloudflare's "İstekler", "Request" the design templates'): the segment is "Data requests", the tab "The request". A new text here gets its Turkish through `php tools/tr_add.php` with "başvuru".
- The bell's two `privacy_request` lines name the segment "Contacts › Privacy centre › Data requests" ("Başvurular"); until the bug hunt of 2026-12-03 they still said "Requests", and the eBay line's Turkish "Talepler".

## Why?
- Plan privacy-centre-first-use (2026-12-02): one screen gave a request three Turkish names ("İstekler" and "İstek" on the segment and tab, "Başvuru ekle", "Talep" in the steps). KVKK says "başvuru".
- A key is the English text, so one English text has one Turkish: a text shared with another meaning gets its own English here instead of a second Turkish.

Related: docs/memory/core/privacy-requests.md, docs/memory/core/translation-rules.md
