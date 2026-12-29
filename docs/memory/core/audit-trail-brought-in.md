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

## Who writes it?
- Products file (`import_products.php`): the line it wrote before, one for each product really changed. A file exported, edited and read again marks the changed texts alone.
- Site import: product, the groups and attributes it makes, an attribute it adds an option to, short links. Its pages, files and records are known by `import_items`; the rows of products and short links are swept after 30 days, the line stays.
- Short links file: one line a link added or given another address.
- Import My Site, Import ZIP File, the design ZIP: pages, files and the ZIP's own folders.
- Supplier feed: products, variant group and pictures of a draft, once, as the draft is made. A later reading writes price and stock, no text and no line.

## How long is it kept?
- As every line of the trail (`privacy-log-retention.md`, 2 years by default). After that an unmarked text counts as the site's own.

## Which have none?
- A design ZIP opened in the editor: a person saves its pages there. Contacts, users, codes and payments: no kind the keeper reads this way.

Tests: `tests/audit_brought_in_test.php`.
