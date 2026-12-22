---
name: catalog-binding-disabled-no-output
description: A switched-off feature emits no output: catalog bindings, whole calendar, catalog and Favourites widgets, the calendar event view page (pg_sw_feature_off()), canvas twins
---

## What happens to nodes bound to a disabled feature?
- Frontend: `_pg_catalog_binding_disabled()` (`includes/fn/widgets_catalog.php`) drops nodes whose binding depends on a disabled feature from the tree. It runs in the child-filtering phase, so when `search_form` is dropped its input + button go too.
- Designer: `_sdCatalogBindingDisabled()` (style_designer.js) is the MIRROR of the same rule; update both in lockstep.
- The node's wrapper gets `.sd-binding-off` (faded + grayscale) and a badge with the reason (`data-sd-off-reason`, `_sdT('Off — turn it on in the settings panel')`). A pagination's items sit in wrappers without a box (`display: contents`), so there the item itself is faded. Do NOT set `pointer-events:none`: if it cannot be selected it cannot be fixed.

## Which setting disables which binding?
- `action=search_form` / `submit_search`, `value=search_query` → search off.
- `action=open_filters` / `clear_filters`, `section=filters_offcanvas` / `attribute_filters` → only when price + stock + attribute filters are ALL off.
- The listing's "Pagination" off → flags `has_prev_page` / `has_next_page` / `has_more_pages`, links on `__prev_page_url` / `__next_page_url`, the Page links list (`paging.pages`, no binding of its own).
- `filter_chips` / `active_filters` are NOT dropped: they also carry category and search pins, and render nothing when empty anyway.

## Which whole widgets draw nothing while a site feature is off?
- Calendars off (`CALENDARS`, Site Settings › Features): `calendar_view` and `calendar_event_view`. Shop off (`ECOMMERCE`): `catalog_listing` and `wishlist` (Favourites).
- `pg_sw_feature_off($region_type)` (`includes/fn/widgets_catalog.php`) names the feature; the widget dispatcher in `includes/fn/designer.php` returns '' for it. Twin: `_sdWidgetFeatureOff()` fades the widget's root with "Off — turn Calendars on in Features" / "Off — turn the shop on in Features", from `sdDesign.siteFlags.calendars` / `.ecommerce`.
- The classic page types do the same: `get_calendar_event_view_screen_content()` returns '' while Calendars is off, and `get_page.php ?icalendar=true` answers 404 "The requested calendar event could not be found." (#14668, PR #14684: the page still drew the event with its Reserve form and gave its .ics; `tests/calendar_event_view_feature_off_test.php`). The calendar view page: #14663. The classic shop pages and their endpoints: `commerce/shop-off-classic-pages.md`.
- Symptom fixed (#14247, PR #14261): a template's calendar grid with its picker and "Update", and the gift list with "Add to cart", still drew after the feature was switched off.

## What must filter switches in the designer do?
- Filter switches must call both `render()` AND `renderProperties()`, otherwise the canvas does not show the fading.

- The wider designer list (checkout widgets, Ad Region, My Invoices, affiliate form) and the panel's amber line: `feature-off-widget-badge.md`.

Related: docs/memory/designer/catalog-listing-system-widget.md, docs/memory/designer/frontend-conventions-layers.md, docs/memory/designer/feature-off-widget-badge.md
