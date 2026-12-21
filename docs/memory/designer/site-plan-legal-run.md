---
name: site-plan-legal-run
description: What a "Describe it" run does with the plan's legal answers (SC4): legal pages made with the kit, the documents switched on at Publish, "Later" rows on the last line, what is still left
module: site_legal
---

## What does the run do with the answers?
- `_sdSiteRunKit()` sends `pg_site_plan.legal` with `designer/site_kit`; `pg_site_kit_prepare()` keeps the rows that ask something (`pg_site_legal_plan()`: a missing row with make, page or later; "It is at…" needs its page) and adds them to the kit (`pg_site_legal_kit()`).
- "Make it in this design": `pg_site_legal_page()` among the kit's pages, named and titled as the plan's row, its content put in a root's `<main>` as a template page's (the builder's bare list opened as an empty page), opened as draft tabs with the kit through the template opening path. No model writes it.
- "Switch it on" (the documents row): the marker part `legal_documents` in the answer's `kit_parts`; Publish (`designer/template_setup` with `kit`) lists and switches on Settings › Legal Documents (`pg_site_legal_documents_setup()`). `pg_site_kit()` drops the marker.
- "Later": the answer's `legal_later` names; the run's last line says "Legal pages left for later: …" (`site-run-check.md`).

## What is still left?
- The KVKK page in Settings › Visitors and privacy and the checkout's Terms Page are not set yet, for a page made or chosen: a made page has no id before the save, and Publish's set-up runs before it. Next part of SC4.
- The checkout's Terms Page: `submit_order.php` asks for the old `terms` box when a checkout page has one and its last draw was not recorded without it (`commerce/checkout-terms-checkbox.md`); the designer's express order widget draws `agree_terms`. Check that before setting it on a designer checkout.
- A "Later" row on the set-up card: not shown yet.

## Tests?
- `tests/site_legal_test.php`: `pg_site_legal_plan()` (which rows act), `pg_site_legal_kit()` (pages, marker part, later names); `tests/site_run_test.php`: the later rows on the last line; `tests/site_kit_run_test.php`: the request carries the rows.

Related: docs/memory/designer/site-plan-legal.md, docs/memory/designer/site-run-check.md, docs/memory/designer/site-kit-publish.md
