---
name: two-sites-become-one-hunt
description: Bug hunt along one story (2026-12-23): a company buys another and takes its site into its own; imports, redirects, merging and taking an import back, and what falls between them
module: importers
---

## Which story was walked?
- A site with a shop takes in another firm's articles, pages, products, contacts and redirects from its export files, merges duplicates, takes one wrong import back, and asks whether everything arrived and who was written to.

## What was fixed?
- A person on file who said no in the other firm's file stayed subscribed, without a word (`import-skipped-rows.md`).
- Undo deleted an imported contact that had sent a form, or into which the firm's own older contact had been merged: the form and the older contact's records then pointed at nobody. It now stays when any record of a person's or staff's doing points at it, or the audit trail has a merge into it (`pg_import_contact_in_use()`, `import-shopify.md`).
- A redirect from the other firm's old address took over a live product or article of the site at the same address (`import-redirects.md`).
- The same export uploaded after 30 days doubled every article and comment; another shop's product under the same handle was skipped as imported; an item deleted since was said to be there; a product skipped for its SKU left its old address dead without a word (`import-skipped-rows.md`).

## What was tried on a sandbox?
- Shopify products and customers, Wix contacts and the WordPress fixture, each twice and after 31 days (the clock moved in the table); Merge Contacts, then undo; the old addresses under another host name; `import.php` at 1440 and 390 px, light and dark.

## What read clean?
- Old addresses under the bought domain: trailing slash, letter case and query string kept, 301.
- The campaign send asks every contact of an address, so one refusal is enough once it is on file.

## What was left?
- A gift card gets a generated code only (`add_gift_card.php`): the codes the other firm's customers hold cannot be brought in, new ones have to be given out.
- The importers read no orders: an imported customer finds no order from the other site.
- Two duplicate products have no merge: one is switched off or deleted, and its links are changed by hand.
- Short links typed or imported from a CSV may still take over a live product's address: there somebody chose the name.
- Not tried: first sign-in of imported customers and Import Users / Import Contacts / Import Products (files other work held), invoices, footers and search results after the renaming (`company-renamed-hunt.md`, `site-moved-address-hunt.md`).

Related: docs/memory/platform/import-skipped-rows.md, docs/memory/platform/content-import-hunt.md, docs/memory/core/contact-merge-hunt.md
