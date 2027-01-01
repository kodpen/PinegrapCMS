---
name: readme-common-questions
description: The README's "Common questions" section in its three languages: where it stands, why the Turkish one differs, and where in the code each answer is proven
---

## Where is the section?
- Right above "System requirements" in `README.md`, `README.tr.md` ("Sık sorulanlar") and `README.de.md` ("Häufige Fragen").
- The German text is a translation of the English one. The Turkish one is written for what people in Turkey ask (iyzico, PayTR, Trendyol, n11, e-invoice), so its questions need not match.
- A question ends with `<br>`: a file on GitHub joins a bare line break to the next line.

## What is each answer tied to?
- `web.config`: the installer writes it with `pg_server_config_default()` when the web root has none and is writable, else it adds the missing blocks or says it could not write (`platform/server-config-web-root-rules.md`).
- A paid web order invoiced on its own: `pg_erp_auto_invoice()`, off until chosen in Site Settings › Accounting (`erp/erp-auto-invoice.md`).
- e-Invoice over Logo İşbaşı and Paraşüt: the drivers' `submit_invoice` (`erp/erp-edoc-driver-layer.md`). The delivery note is the ERP's own, not an e-İrsaliye (`erp/erp-internal-waybill.md`).
- A change to one of these is corrected in all three READMEs.

## What do "Marketplaces and feeds" and "Start fast" name?
- Every connector of `mp_providers()` that has both `push_stock_price` and `pull_orders`: Amazon, eBay, Etsy, TikTok Shop, Trendyol, n11. Merchant Center takes no orders and is named as a feed.
- Every kind of `pg_import_kinds()`. Squarespace's export holds pages, posts and products; Webflow's and Wix's hold collections and products, no pages (`platform/import-sources.md`).

Related: docs/memory/workflow/readme-screenshots.md, docs/memory/workflow/readme-ai-section.md
