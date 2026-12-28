---
name: site-keeper-whose-words
description: Which titles, names and descriptions of reports and lists a Site keeper's run is given (site_keeper_whose_words.php): only what staff wrote; else figures and the record's number
---

## What is the rule?
- Architect (2026-12-28): words count as the site's own only where staff wrote them. A run that may still write by itself (`ws_keeper_run_clean()`, or its right after the web still open) is given a title, a name, an address or a description only then. Of the rest it gets the figures and the record's number, so a duty may still choose a subject from what visitors look at. The publication does not wait for it.
- What cannot be proved is not told. The answer says so once (`WS_KEEPER_WORDS_LEFT_OUT`).
- A run that waits for a person anyway gets the answer as it is.

## Where does it stand?
- `ws_keeper_words_given()`, called once in `ws_keeper_tool_run()`. `ws_keeper_words_looked()` lists the answers it looks through: `read_report` top_content, page_clicks, page, vitals, seo_issues; `read_site` pages, products, products_picture_no_text, inventory, product_groups, files, artifacts.
- A row that is not proved keeps numbers and the software's own codes and dates alone (`ws_keeper_words_bare()`), so a new text field is left out by itself.
- `search` and `not_found` are words from outside as before (`job-outside-words-mark.md`).
- What a customer, a visitor or another firm can type into (orders, bookings, invoices, search words, missing addresses) is `typed` in `ws_keeper_facts_ways()`: an article written after such a reading waits for a person with "sources", also where words from outside were allowed. Figures alone do not make it wait.
- Sales, visitors and lead sources depend on what they are split by: `ws_keeper_facts_splits()` lists the values only the software or staff write (channel, device, offer, status); a campaign, a referrer, a country from an order's form or a value not on the list waits.

## How is it proved?
- A record of a form: `ws_keeper_site_texts()` (`site-keeper-site-text.md`).
- A page, a product, a group: no change by an application, by a member, by a job that made it, by an assistant other than a run of the keeper that knew nothing from outside, none brought by the importer. Without the audit trail nothing is proved.
- A file's name: uploaded by staff, no form's upload, not imported, not touched by an application. Its description: the last line of the audit trail that set one is staff's in the panel and holds what stands there. A photo service's caption is stored under a person's name without a line, so the two differ.
- A click's label and address are the page as it was drawn, so they are never told.

## What does it cost?
- A file whose uploader's account is gone is listed by its number, and a description older than the audit trail is left out.

## Tried?
- On a sandbox (confirmed 1, 2026-12-28): in top_content staff's post kept its title and a record sent from the site its figures and number; a page an application changed lost its name; a file kept its description only with staff's line.
- On a sandbox (confirmed 1, 2026-12-28): a product an application changed came with its number, price and stock alone; visits by campaign counted as a missing source, visits by channel did not.

Tests: `tests/site_keeper_whose_words_test.php`.

Related: docs/memory/workspace/site-keeper-second-facts.md, docs/memory/workspace/site-keeper-after-web-reads.md
