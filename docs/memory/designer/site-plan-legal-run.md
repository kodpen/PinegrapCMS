---
name: site-plan-legal-run
description: What a "Describe it" run does with the legal answers: pages made with the kit, documents switched on, KVKK page and Terms Page set after the save, "Later" rows on the last line and the set-up card
module: site_legal
---

## What does the run do with the answers?
- `_sdSiteRunKit()` sends `pg_site_plan.legal` with `designer/site_kit`; `pg_site_kit_prepare()` keeps the rows that ask something (`pg_site_legal_plan()`: a missing row with make, page or later, "It is at…" needs its page; a found terms row) and adds them to the kit (`pg_site_legal_kit()`).
- "Make it in this design": `pg_site_legal_page()` among the kit's pages, named and titled as the plan's row, its content put in a root's `<main>` as a template page's (the builder's bare list opened as an empty page), opened as draft tabs with the kit through the template opening path. No model writes it.
- "Switch it on" (the documents row): the marker part `legal_documents` in the answer's `kit_parts`; Publish (`designer/template_setup` with `kit`) lists and switches on Settings › Legal Documents (`pg_site_legal_documents_setup()`). `pg_site_kit()` drops the marker.
- "Later": the answer's `legal_later` names; the run's last line says "Legal pages left for later: …" (`site-run-check.md`).

## How are the KVKK page and the Terms Page set?
- The kit's answer carries `legal_set` (`pg_site_legal_set_rows()`): a row for kvkk and terms answered "Make it in this design" (`page` = `tab:<draft tab>`) or "It is at…" (`page` = the id); terms adds `on` = the kit's checkout tab. "Later" sets nothing. A Terms Page found on the site's checkout is a row too when the kit makes a checkout page: each checkout page has its own, and the new one had none while the check said "Already there".
- A made page has no id before the save, and Publish's set-up runs before it: `_sdSiteLegalAfterSave()` in `style_designer.src.js` runs after `_pgTabsAfterSave()`, swaps tabs for the ids the save gave and posts `designer/site_legal_setup`. A row whose tab is still unsaved waits for the next save. A first save's redirect waits for the post; its lines are carried to the editor it opens.
- `pg_site_legal_settings_setup()` (role Manager or above): `config.ecommerce_kvkk_page_id`, and `terms_page_id` on the kit's checkout page (its `express_order_pages` row added by `pg_express_order_page_row_add()` when its first draw has not come), else on the site's first checkout page. The SQL comes from the pure `pg_site_legal_settings_plan()`. With "Show the KVKK notice" off, the line says where to switch it on; the switch is not changed.
- A setting that points at another page of the site by the time of the save (chosen since the plan) is kept: "Another page was chosen in the meantime, so /… is kept." It was written over before. One pointing at a page gone or in the Recycle Bin gives way.
- Before PR #17383 the checkout refused designer orders once a Terms Page was set (`commerce/checkout-terms-checkbox.md`); both boxes now count.

## Where do the "Later" rows stay?
- On the run's last line ("Legal pages left for later: …", `site-run-check.md`) and in the save's lines.
- On the dashboard's set-up card: the post keeps their keys as `legal_later` in the `launch_journey` row (`pg_site_legal_later_stored()`); `pg_launch_journey_facts()` names those still missing (`pg_site_legal_later_left()`, a row found since drops out), and the legal step is to do with "Legal pages left for later: …" (reason `legal_later`, after the other legal reasons).

## Tests?
- `tests/site_legal_test.php`: `pg_site_legal_plan()` (which rows act), `pg_site_legal_kit()` (pages, marker part, later names); `tests/site_legal_setup_test.php`: the set rows, the after-save post in Node, the writes, "Later", the card, the terms boxes; `tests/site_run_test.php`: the later rows on the last line; `tests/site_kit_run_test.php`: the request carries the rows.

Related: docs/memory/designer/site-plan-legal.md, docs/memory/designer/site-run-check.md, docs/memory/designer/site-kit-publish.md
