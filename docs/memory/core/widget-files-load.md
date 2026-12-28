---
name: widget-files-load
description: How the files of a site's widgets are loaded: pg_widget_load() by family, the doors that call it, the helpers in widget_helpers.php that stay in every load, what the core costs a page
module: widget_load, widget_helpers
---

## Who loads a widget's files?
- `pg_widget_load('<family>')` in `includes/fn/widget_load.php`: one list says which files a family has. The door that draws, saves or reads a widget names the family, never the files.
- Out of `functions.php` (thirty-two; one file each, `comments` two): `menu`, `ad_region`, `tag_cloud`, `google_reviews`, `accessibility`, `data_view`, `folder_view`, `photo_gallery`, `language`, `error`, `calendar`.
- And `comments` (`widget-comments-load.md`), the eight of the cart and checkout (`widget-cart-load.md`), `account`, `affiliate_sign_up` and `booking` (`widget-account-load.md`), `catalog` and `wishlist` (`widget-catalog-load.md`), the lists, part forms and starters (`widget-small-families-load.md`). `template` is what the design template files call.
- What stays in `functions.php` and why: `widget-families-left.md`.
- A new widget kind: its file goes in the list, its branch in `_expand_system_widgets()` loads it.

## Which doors load them?
- Every drawn page, a job's, an e-mail's and the search index's too, goes through `get_page_content.php` to `_expand_system_widgets()` (`includes/fn/designer.php`): each kind's branch loads its family, so nothing outside a visit needs a load of its own to draw. Drawn this way: `membership_job.php`, `recurring_payment_job.php`, `update_search_index.php`, `seo_structure.php`, the mails of `mail.php`, `form_mails.php`, `order_completion.php` and `campaign_present_text.php`.
- What asks a family without drawing loads it itself: the designer's screens, privacy settings, the accessibility screen, the file usage search, the search index, the form endpoints.
- `get_file.php` does not load `functions.php`. Its sign-in redirect (`includes/file_sign_in.php`) names each module it needs, `widget_load` and `widget_helpers` included. Symptom when one is missing: a signed-out visitor who opens a private file gets a fatal error. Tests: `file_designed_sign_in_test.php`, `file_access_ended_test.php`.

## What stays in every load?
- `includes/fn/widget_helpers.php`: 56 small functions many files ask (which page holds a widget, a product's name, the sign-in address, whether a member is signed in). A function goes in only when it draws nothing and loads nothing. 0.19 MB (PHP 8.6).
- The core (`widgets.php`, `widgets_parts.php`, `widgets_parts_anywhere.php`, `widgets_lists.php` and the lists of product, menu, tree, calendar, paging and data, conditions, attrs, finish, fill, entity_fields) is still in `functions.php`.

## What does the core cost a drawn page?
Measured 2026-12-26 on a sandbox, peak MB of one request without opcache; "out" is the core loaded only when a page holds a widget (confirmed 1, 2026-12-26).

| Request | 7.1 | 7.1 out | 8.6 | 8.6 out |
|---|---|---|---|---|
| page without a widget | 82.8 | 79.0 | 80.5 | 77.0 |
| page with a menu widget | 83.3 | 83.4 | 80.9 | 81.5 |
| panel's first screen | 89.2 | 85.3 | 86.5 | 83.1 |
| membership job | 79.8 | 76.0 | 78.1 | 76.4 |
| Site API, one page read | 148.3 | 144.4 | 140.9 | 137.5 |

- A page with a widget gains nothing. `get_page.php` asks `pg_sw_record_view_seen()` after every page: with the core out it has to be in the helpers.
- Outside the core about 70 places ask `function_exists()` for a core function: each loads the file before the core leaves.

## How is it proved?
- `tests/functions_manifest_load_test.php` reads `pg_widget_load('<word>')` as a load of that family; a family put together at run time counts as no load.
- `tests/widget_load_test.php` draws every kind of the family on one page, and a page without any, in a request that loads what `functions.php` does.

Related: docs/memory/core/widget-families-left.md, docs/memory/core/functions-manifest-load.md, docs/memory/core/picture-files-load.md, docs/memory/platform/request-memory-limit.md
