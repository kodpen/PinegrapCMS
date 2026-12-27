---
name: page-by-type-recycle-bin
description: A link whose page is found by its type (shop, product, calendar event, import redirect, Mailchimp product address) skips a page in the Recycle Bin: which lookups, which helper, what is left
module: content, widgets, widgets_wishlist, importers
---

## Why does a lookup by page type need the bin left out?
- A page in the Recycle Bin keeps its `page_type`; its name becomes the parked `/pgbin_<id>_…`, which answers 410. A link made from a lookup by type alone leads there, even with a live page of the type beside it.
- One page wanted: `pg_page_type_live_row($type, $columns)` (`includes/fn/content.php`, lowest id outside the bin, null with none). A list or another order: add `pg_designer_not_binned_sql('page_folder')` to the query.
- An access check on the page's folder is not enough: the bin is private for visitors, but a Manager or above may view every folder.

## Which links were fixed (2026-12-22)?
- The Favourites widget's shop link (`pg_wishlist_widget_shop_url()`, type `catalog`): with none left the link drops.
- The content import's redirects (`pg_import_redirect_destination()`): a product's page and a record's page, designed or classic (`platform/import-record-page.md`); with none the redirect is skipped with a reason.
- The automatic product page (`pg_sw_auto_catalog_detail_page()`: lists, cart, search, feeds): only a signed-in Manager or above got the binned page.
- The calendar widget's event links (`_pg_sw_calendar_event_page_url()`, type `calendar event view`): with none the rows print without a link.
- The product address the Mailchimp sync sends (`mailchimp.php`, type `catalog detail`, the last changed one in the site map).
- The sign-in, account and order pages: `sign-in-page-recycle-bin.md`.

## What of a detail page a setting chose?
- `pg_sw_live_page_name($page_id)` (`includes/fn/widgets.php`) answers '' for a page in the bin (#18096). A record list, My Account's submissions and a form feed then link no record page; a product link goes to the site's own pick (`pg_sw_catalog_detail_page_name()`); a record's name under a list's address is not sent on.

## What is not covered?
- Any other page a setting names by its id (a widget's shop page, a calendar's event page) is linked to as chosen, in the bin too.

Tests: `tests/page_type_live_links_test.php`.
