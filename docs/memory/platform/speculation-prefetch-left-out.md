---
name: speculation-prefetch-left-out
description: What the Speculation Rules block leaves out: link paths, page types, and designer pages whose system widget signs in or out, runs cart or checkout or shows an account
module: speculation
---

## Which link addresses are dropped before any page is read?
- `pg_speculation_path()`: anchors, other schemes, other hosts (allowed: `HOSTNAME`, `HOSTNAME_SETTING`), relative paths, any `?`, paths outside `PATH`, the software directory (panel, `get_file`, sign-out), a last segment with a file extension other than `.html`/`.htm` (an extension holds a letter: a page name ending in a dot and digits, `kampanya-2.0`, `arsiv-2026.12`, is kept; before the second hunt of 2026-12-18 it was left out), dot segments.

## Which pages are left out?
- Then one query reads the named pages and the home page: only an existing page whose folder is `public` and not archived and whose type `pg_speculation_page_type_kept()` lists (standard, folder view, photo gallery, catalog, catalog detail, calendar view, calendar event view, form list/item view, form view directory, custom form). Sign-in, sign-out, registration, cart, order, checkout, account and password pages, search results and any type added later are left out. The page shown is left out.
- An archived folder's page (`folder.folder_archived`) answers 410 and writes an "access denied to archived page" activity entry on every request; before the fix a pointer resting on a menu link to it wrote one.

## How is a visual designer page left out?
- A visual designer page is type `standard`; a system widget does the work. Before #4012 such sign-in, sign-out, password, cart and checkout pages were listed (`/cikis` too). Now a page is left out (`acting`) when its tree (`pg_page_tree_sql_expr()`) holds a `sharedId` of a system widget that `pg_speculation_widget_kept()` refuses: the widget of each page type left out (`pg_sw_page_type_widgets()`), every `account_*` kind and `wishlist`.
- `login_region` and `cart_link` keep a page: they sit in every page's header. Only widgets placed in the page's own tree count, not ones inside another shared component (as `pg_sw_widget_pages()`). Covers navbar links and Menu widget rows alike.

## What do its reads cost?
- Two queries on every page drawn for a signed-out visitor that has a menu or navbar link (a page the page cache answers runs none). The first reads the linked pages with their trees, the second the settings of the components those trees place, by id (`pg_speculation_tree_ids()`, `pg_speculation_acting_widget_ids()`).
- Until #21054 the database searched each tree with two `LIKE`s for each acting widget of the site, and all components for the acting ones: 17.5 and 1.6 ms of a 64 ms page (sandbox, 2026-12-25, 5 linked pages, 57 components). Now 0.4 and 0.1 ms, the same block.
- The answer is not kept between requests: a kept one has to fall with a page, its folder's access and its widgets, asking the page cache's number for that is a query itself, so one light query would be saved.

Tests: `tests/speculation_rules_test.php`. Overview: `speculation-prefetch.md`. Bug hunts: `speculation-prefetch-hunt.md`.
