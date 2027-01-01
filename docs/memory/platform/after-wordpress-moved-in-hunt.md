---
name: after-wordpress-moved-in-hunt
description: Bug hunt of the first three months after a WordPress site and its WooCommerce shop moved in with Content > Import - what imported records, files, products and comments meet afterwards
module: importers
---

## Which story was walked?
- A small firm's articles, pages, pictures, comments, three authors and a shop of 40 products (8 with variations) come in with Content > Import; then the site lives with them as if they had been made here (#24209, 2027-01-01).
- Walked on two sandboxes, the classic sample site and a new site made with the Store template, beside a stand-in of the old site that served the pictures.

## What was fixed?
- On a classic site every old article address led to a 404 (`import-record-page.md`).
- Where used did not search the text of records (`file-manager-where-used-by-id.md`).
- Of several articles with one featured picture only the first got it (`import-record-texts.md`).
- A sale price with an end day stayed for good without a word (`import-woocommerce-type-and-sale.md`).
- In a plain text body the cells of a table ran together and the pictures went without a word; videos were dropped or left as bare text; the article's own pictures were stored without `{path}`, so the Site API gave them without the host (`import-record-texts.md`).
- Of a WordPress file without line breaks every second author was missed (`pg_import_wp_site()`).

## What read clean?
- An imported article opened in Edit Submitted Form and saved unchanged: the same text, tables, dates and pictures.
- Renamed twice: the WordPress address and both names end at today's address in one or two 301s, the query kept. Turkish letters in any case, with and without a trailing slash.
- List, search, category link, RSS and the share picture; comments in their thread, the held one held.
- The second upload, three weeks newer: only the new article and comment come in, an edited one stays edited, one deleted here stays deleted.
- Undo after comments of visitors: nothing is left behind; the products go to the Recycle Bin.
- A variation opens, goes into the cart and gets a shipping method.

## What was left?
- Needs a decision: undo deletes a picture that something made since shows (#24215); an article imported after the 30 days belongs to nobody (#24216); links in a text to files of the old site go dead (#24217).
- Figures and captions: `<figure>` goes and the caption stands as text behind the picture, as in every rich text field.
- Not tried: an order paid to the end, returns, feeds and marketplaces, bulk price change, the second language, accounts switched on, deleted or merged, a data request of a comment's writer, a copy of the site on a new server.

## How is the old site played on a sandbox?
- A public address on the loopback of the sandbox's network (`ip netns exec pinegrap-8000 ip addr add …/32 dev lo`), its name in `/etc/hosts`, a small HTTPS server with a certificate of your own, and in `data/config.php` `CURL_CA_BUNDLE` and the name in `no_proxy`. The import's address check then lets it through.

Tests: `tests/after_wordpress_moved_in_test.php`.

Related: docs/memory/platform/content-import-hunt.md, docs/memory/platform/import-skipped-rows.md, docs/memory/platform/two-sites-become-one-hunt.md
