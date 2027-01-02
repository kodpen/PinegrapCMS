---
name: import-redirects
description: Content import redirects (2026.11.0): which items keep their old address as a 301 short link, destinations, refusals, report line, CSV download, undo
module: importers
---

## Which items get a redirect?
- After a made item `pg_import_run()` calls `pg_import_redirect_after()` (`includes/import/write_redirect.php`), which answers one line per redirect.
- The old addresses (`pg_import_redirect_old_addresses()`, pure): a WordPress or Squarespace post or page by its link (`data.link`; a `?p=` address has no path and gets none), a Shopify product at `/products/<handle>` (the handle from the source key), a Squarespace product at both its addresses (`data.addresses`, `import-squarespace.md`), a Webflow product at `/product/<handle>` (`data.addresses`, `import-webflow.md`), one name once.
- A file that is not a picture, by its path: `import-file-redirects.md`.
- The WooCommerce products export carries no address: the WordPress export does (`import-shop-posts.md`). Contacts have none; categories are names in the exports.
- The first redirect's `import_items` key is `redirect:<item key>`, a later one's ends in `:<n>` (`pg_import_redirect_source_key()`, cut to 191 characters with the number kept).
- The name is the old path through `pg_short_link_name_from_address($address, '/')`: the old host dropped, decoded, stored form, so a visitor's `/2020/01/post/` finds it (`short-link-names.md`).

## Where does it lead?
- Page: destination page (it follows a later rename; an imported page is a draft until it is published).
- Product: the select group its variations are chosen in (`pg_import_redirect_product_set()`), a product without one its own page, on the page `pg_import_product_page()` gives, designed or classic (`import-record-page.md`); with none it is skipped with a reason.
- Record: a URL to its address on the form's record page, designed or classic (`import-record-page.md`; its name, else `?r=<code>`; a classic record page answers for no name, so the name stands under its list: `/blog/<name>`, `pg_import_item_named_page()`), with the site's `PATH` in front: a short link's `/x` is read from the host's root, and before #15156 a site at `/cms/` sent it out of the site. An incomplete record gets no redirect.
- 301, link mode permanent, `created_user_id` the importing person.

## When is none added?
- A page made under its old address (a root WordPress page `/about/` becomes page `about`), a file stored under its old path: `pg_import_redirect_is_own_address()` (pure, case ignored) returns no redirect and no line. Before, the report listed it as "in use on this site already". A record shown at its old address (a post at `/blog/x/` on record page `blog`) gets none either (`pg_import_redirect_is_own_url()`); before #15156 each was a Skipped line "would send visitors to its own address".
- `pg_short_link_name_problem()`, a `*` in the path (it would be a pattern), a name any page, file or link holds (`check_name_availability()`: nothing is replaced), the loop checks (`pg_short_link_redirect_columns()`), before 11.0.12. Each is a report line of kind Redirects with the reason; the counts have a `redirect` row.
- An address the site answers after a page's name is in use too: a live product, group or record (`pg_import_redirect_address_live()`). The router asks short links first, so the link would take it over.

## Where are they listed and how do they go?
- The report card Redirects names the count and downloads them as `import.php?id=<n>&export=redirects` (`pg_short_link_csv()`, the short links screen's from,to,code format). They are ordinary short links on that screen too.
- Each is an `import_items` row kind `redirect` written right after its item, so undo (newest first) deletes the link before its item; a page or product delete removes its links itself as well. `pg_import_write_redirect()` takes a reader's own redirect items (`from`, `to`; Webflow's redirects file); one with `data.error` is skipped with that reason, which `pg_import_precheck_redirect()` gives the dry run, as it does a taken or looping name (`pg_import_redirect_problem()`, asked by the run too).

Tests: `tests/import_redirect_test.php`.
