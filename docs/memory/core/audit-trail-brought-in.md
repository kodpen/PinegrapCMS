---
name: audit-trail-brought-in
description: The trail line of a text an import or a supplier feed brought in (brought_in), who writes it, how large it is, how the Site keeper reads it, which imports have none
module: audit
---

## What marks a text from outside?
- `brought_in` as the first key of a line's `after_json`: 1 for an import. Whoever pressed the button and whatever the line's source, its words are another hand's (`ws_keeper_words_hand()`), until staff write the text anew. Before, a product file's texts counted as the importing person's own, and a feed's or an imported group's as the site's.
- `pg_audit_brought($table, $ids)`: a short `create` line that holds the mark alone, "all the record held then". For writers that left no line.
- `pg_audit_as_brought(true)` … `pg_audit_as_brought($was)`: the lines written between carry the mark beside their fields. For a writer that already writes its line: no second one.
- The mark is a number, so a line with figures only stays out of the reading (`WS_KEEPER_WORDS_NONE`).
- A marked line too large to keep holds `brought_in`, `truncated` and `fields`; the screen, the CSV and the Excel file name the changed fields, each "Too large to keep" (`pg_audit_view_side()`). Before, they named `truncated` and `fields`.

## Who writes it?
- Products file (`import_products.php`): the line it wrote before, one for each product really changed. A file exported, edited and read again marks the changed texts alone.
- Site import: product, the groups and attributes it makes, an attribute it adds an option to, short links. Its pages, files and records are known by `import_items`; the rows of products and short links are swept after 30 days, the line stays.
- Short links file: one line a link added or given another address.
- Import My Site, Import ZIP File, the design ZIP: pages and files; of the design ZIP its folders too.
- Supplier feed: products, variant group and pictures of a draft, once, as the draft is made. A later reading writes price and stock, no text and no line.

## How long is it kept?
- As every line of the trail (`privacy-log-retention.md`, 2 years by default). After that an unmarked text counts as the site's own.

## What does it cost?
- On a sandbox (confirmed 1, 2026-12-29): one line a record. 300 products with 40 groups of a site import: 371 lines of 16 bytes in `after_json`. 2,000 products of a file: as many lines as before, 15 bytes longer each. The same file or feed read again: none.
- Times, old code and new in turn, two rounds: a line costs about 0.3 ms. 500 short links 0.27 s, then 0.43 s; 500 products of a site import 8.3 s, then 8.6 s; 2,000 products of a file through the browser 6 to 9 s with both.
- Asking after 2,000 marked products at once took the reading 1.5 s, 0.04 s with none marked; a list asks after its own rows alone.

## Which have none?
- A design ZIP opened in the editor: a person saves its pages there. Contacts, users, codes and payments: no kind the keeper reads this way.

Tests: `tests/audit_brought_in_test.php`.
