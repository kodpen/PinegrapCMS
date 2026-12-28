---
name: site-keeper-whose-words
description: Which titles and names a Site keeper's run is given (site_keeper_whose_words.php): a record known to be another hand's by number and figures in lists, and a run that opens it waits
---

## What is the rule?
- Architect (2026-12-28): one rule for a list and for an opened record. A page, a product, a product group or a file known to come from another hand is told by its number and figures in a list, and a run that opens it knows words from outside from then on, so what it writes waits for a person. A record of which nothing is known counts as the site's own.
- It holds for a run that may still write by itself (`ws_keeper_run_clean()`, or its right after the web still open). A run that waits anyway gets the answer as it is.
- The publication does not wait for a list; the answer says that words were left out (`WS_KEEPER_WORDS_LEFT_OUT`).

## Who is a known other hand?
`ws_keeper_words_foreign()`:
- a line of the audit trail of an application, of a member, or of a visitor who made the record; one such line is enough, also where staff edited it later. An application's update that changed only numbers, dates or a yes and no (stock, price, order) does not count (`WS_KEEPER_WORDS_NONE`); a line that does not tell its fields does, and a creation always
- what an assistant that knew words from outside wrote with no person's yes (`ws_ai_changes.applied_by_kind`)
- the site importer's list (`import_items`)
- a supplier feed's rows (`supplier_feed_items`, not dismissed)
- a file sent in with a form, or a member's.
A form's record has its own rule, the same for both: `ws_keeper_site_texts()` (`site-keeper-site-text.md`).

## What is not seen?
- A text that came in by an import or a feed that left no line: it counts as the site's own. So does a line older than the trail is kept. Behind it stands the second check with its control (`site-keeper-second-door.md`).
- Architect (2026-12-28): the line that imports and feeds should leave is the first work on the Site keeper after the version is cut.

## Where does it stand?
- `ws_keeper_words_given()`, called once in `ws_keeper_tool_run()`; `ws_keeper_words_judged()` is the rule itself, tested without a database.
- Lists (`ws_keeper_words_looked()`): `read_report` top_content, page_clicks, page, vitals, seo_issues; `read_site` pages, products, products_picture_no_text, inventory, product_groups, files, artifacts; `search_records` page, product, product_group, file.
- Opened (`ws_keeper_words_opened()`): `read_record` and `read_page` of those kinds; a record named in the answer by its tag counts too.
- Started by an event (`ws_keeper_words_start()`, from `ws_keeper_run_config()`): a duty whose text is filled with values of a record known to be another hand's waits from its start. A text without values is told the record's number alone.
- A row without its words keeps numbers and the software's own codes and dates (`ws_keeper_words_bare()`), so a new text field is left out by itself. A click's label and an address of no record are never told.

## What of customers' and visitors' words?
- What a customer, a visitor or another firm can type into (orders, bookings, invoices, search words, missing addresses) is `typed` in `ws_keeper_facts_ways()`: an article written after it waits with "sources", also where words from outside were allowed. Figures alone do not make it wait.
- Sales, visitors and lead sources depend on their split: `ws_keeper_facts_splits()` lists the values only the software or staff write (channel, device, offer, status); any other waits.

## Tried?
- On a sandbox (confirmed 1, 2026-12-28): a page with an application's line and a product with a feed's row came by number in the list and marked the run once opened; others came with their names and marked nothing. An application's line of stock and price alone marked nothing, one with a description did, also as what woke a duty.
- Not tried: a real shop's data; `read_page` (refused to the trial duty, the unit test alone covers it).

Tests: `tests/site_keeper_whose_words_test.php`.
