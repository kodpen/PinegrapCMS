---
name: site-plan-legal
description: The legal check of a "Describe it" plan (SC4): the "Legal pages" rows, how each is found, the three answers, the legal page builder, what the run does with the answers
module: site_legal
---

## Which items does the check list?
- `pg_site_legal_items()` (`includes/fn/site_legal.php`), in order: KVKK notice, privacy policy, cookie policy (a site that collects personal data: the kit's account or inbox part); legal documents, returns and withdrawal, terms of sale, seller information, accessibility statement (the shop part). `pg_site_legal_needs($parts)`.
- The list is the plan's (`plans/site-complete-legal.md`); the legal list for Turkey is the owner's to confirm.

## How is a row found?
- KVKK notice: only the page set in Settings › Visitors and privacy (`ECOMMERCE_KVKK_PAGE_ID`), while the page is there. Terms of sale: only the first checkout page's Terms Page (`express_order_pages`, then `order_preview_pages`, `terms_page_id`). Legal documents: the switch `ECOMMERCE_LEGAL_DOCUMENTS`.
- The others: a site page whose whole folded name matches the item's `is` pattern (`privacy-policy`, `cerez-politikasi`, `iade-kosullari`, `satici-bilgileri`), or is the item's own address in the panel's language (`-2` too). A found row cannot be answered otherwise, so a word alone is not enough: `best-sellers` read as seller information, `cookie-recipes` as the cookie policy. A name that says it on some sites only (`cookies`) is the item's `maybe`: missing, with that page as `suggest`. `words` only narrow the SQL search.
- A KVKK or terms row not set but with a page recognised by its name has it as `suggest`; the screen starts that row answered "It is at…" that page.
- A page in the Recycle Bin counts nowhere (rows, picker, settings, the checkout page the Terms Page is written to), nor a checkout row whose page is gone or binned: a deleted policy read "Already there" before.
- `pg_site_legal_rows()` is pure; `pg_site_legal_site()` reads the site (pages by name, at most `PG_SITE_LEGAL_PICK` = 500, also the picker's list). A site with more: a second query adds the pages the settings name and those named after an item (`pg_site_legal_pages_sql()`); a KVKK page past the first 500 read "Missing" and "Make it" wrote over it.

## What does the plan screen show?
- "Legal pages" under the kit's rows: a row an item, needed ones first; a pill Already there (teal, with "On the page /…" or the switch's place), Missing (amber), Not needed (gray).
- A missing row asks with a `pg-seg`: "Make it in this design", "It is at…" (then a select of the site's pages), "Later". The documents row has "Switch it on" and "Later", no page.
- "Make my site" refuses while a missing row has no answer ("Choose an answer.") or "It is at…" has no page ("Choose the page."), and focuses it.
- Kept in `pg_site_plan.legal` (`legalPlan()`): a needed row each, `key`, `status`, `answer`; `page` for a found row or "It is at…"; `name` and `address` (unique after the plan's and the kit's addresses) for a page made here.

## What does a made legal page hold?
- `pg_site_legal_page($key)`: the template page format (`legal_<key>`, public folder, the item's name as title and address): an h1, the line "Complete every line that starts with "Fill in" before you publish this page, and have it checked.", then an h2 a section (`pg_site_legal_sections()`) with its "Fill in: …" line, muted and italic.
- Seller information takes Pinegrap's own values from `pg_legal_document_seller()` (trade name, address, tax office, tax number, e-mail); MERSİS and phone stay fill-in lines.
- No model writes any of it: `tests/site_legal_test.php` checks the module calls no AI.

## What does the run do with the answers?
- `site-plan-legal-run.md`: the pages made, the documents switch, the KVKK page and the Terms Page set after the save, "Later" on the last line and the set-up card.

## Tests?
- `tests/site_legal_test.php`: needs, rows from settings and pages, not needed, the builder, no model, the Node twin of the answers and the kept rows, the run's rows and the kit with them.

Related: docs/memory/designer/site-plan-kit.md, docs/memory/designer/site-plan-screen.md, docs/memory/commerce/checkout-kvkk-notice.md
