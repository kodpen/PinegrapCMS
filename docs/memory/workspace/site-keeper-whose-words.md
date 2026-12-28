---
name: site-keeper-whose-words
description: Which titles, names and descriptions of reports and lists a Site keeper's run is given (site_keeper_whose_words.php): only what is known to be staff's; pages, products and groups by number
---

## What is the rule?
- Architect (2026-12-28): words count as the site's own only where staff wrote them. A run that may still write by itself (`ws_keeper_run_clean()`, or its right after the web still open) is given a title, a name, an address or a description only then. Of the rest it gets the figures and the record's number, so a duty may still choose a subject. The publication does not wait for it.
- Architect (2026-12-28): "staff wrote it" must be known for the record itself; where the code cannot tell for a kind, the whole kind is told by number and figures.
- What cannot be proved is not told. The answer says so (`WS_KEEPER_WORDS_LEFT_OUT`).
- A run that waits for a person anyway gets the answer as it is.

## Where does it stand?
- `ws_keeper_words_given()`, called once in `ws_keeper_tool_run()`. `ws_keeper_words_looked()` lists the answers it looks through: `read_report` top_content, page_clicks, page, vitals, seo_issues; `read_site` pages, products, products_picture_no_text, inventory, product_groups, files, artifacts.
- A row that is not proved keeps numbers and the software's own codes and dates alone (`ws_keeper_words_bare()`), so a new text field is left out by itself.
- `search` and `not_found` are words from outside as before (`job-outside-words-mark.md`).
- What a customer, a visitor or another firm can type into (orders, bookings, invoices, search words, missing addresses) is `typed` in `ws_keeper_facts_ways()`: an article written after such a reading waits for a person with "sources", also where words from outside were allowed. Figures alone do not make it wait.
- Sales, visitors and lead sources depend on what they are split by: `ws_keeper_facts_splits()` lists the values only the software or staff write (channel, device, offer, status); a campaign, a referrer, a country from an order's form or a value not on the list waits.

## Which kinds can the code tell, and how?
- A form's record: yes, its title, `ws_keeper_site_texts()` (`site-keeper-site-text.md`).
- A file's name and its description, each by itself: yes, `ws_keeper_file_words_hold()`. The last line of the audit trail that set it is an edit (`update`) by staff in the panel and holds what stands there now. A new file's line proves nothing (a copy brings the first one's words). A file an assistant's proposal changed is left out: the trail names who accepted it.
- A page: no. The page designer's save and the design importers leave no line; a copied page and Find & Replace stand as the person who ran them.
- A product, a stock line: no. The product import and a copy leave the same `panel` line as the product screen, and a supplier feed's stock and price none.
- A product group, a variant set: no, `pg_audit_tables()` has no such table.
- A click's label and address: no, they are the page as it was drawn.

## What does it cost?
- A run chooses a page, a product or a group from a list by its number and figures, and opens it to read its name; what it opened then counts by the rules of that reading (`site-keeper-second-facts.md`).
- An uploaded picture has no name or description in the list until staff write one on it in the panel.
- An old shop gets few names: what was written before the audit trail, by the installer, or longer ago than the trail is kept (`privacy_retention.php`) is not known, so it stays a number.

## Tried?
- On a sandbox (confirmed 1, 2026-12-28): a file staff had renamed came with its name, one without a line by its number; pages, product groups, stock lines and top_content came with numbers and figures alone; visits by campaign counted as a missing source, visits by channel did not.
- Not tried on a real shop's data.

Tests: `tests/site_keeper_whose_words_test.php`.

Related: docs/memory/workspace/site-keeper-second-facts.md, docs/memory/workspace/site-keeper-after-web-reads.md
