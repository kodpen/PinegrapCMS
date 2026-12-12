---
name: setup-missing-widget-badge
description: The designer badges the Language Switcher, Booking, Google Reviews and Order Form while what they need from elsewhere is missing, with one amber panel line linking to where it is set up
module: widgets_catalog
---

## Which widgets, and what do they need?
- `pg_sw_widget_setups()` (`includes/fn/widgets_catalog.php`) lists them; its JS twin is `_SD_WIDGET_SETUP` in `style_designer.src.js` (`tests/widget_setup_missing_test.php` compares the two).
- Language Switcher: a second active language. Booking: an enabled service with a length that an enabled staff member with a user takes (`pg_booking_widget_data()`). Google Reviews: the Places API key and the Place ID (`pg_grev_configured()`). Order Form: an enabled product in its enabled product group.
- The Order Form's group is the widget's own, else the one its page's `order_form_pages` row stores, as the renderer reads them.

## How is the designer told?
- `sdDesign.siteFlags`: `languages`, `booking`, `google_reviews` (bools) and `order_form_groups` (the ids `pg_of_groups_with_products()` returns). Each page carries `order_form_group` (`pg_of_page_group()`).
- `pg_sw_widget_setup_missing()` and its twin `_sdWidgetSetupMissing()` return the need, or `order_form_group` (no group chosen anywhere) / `order_form_products` (the group offers nothing), '' when set up. A state not sent is never read as missing.

## What does the designer show?
- Canvas: the widget's root fades with a badge (`_sdWidgetSetupOff()`), e.g. "Off — no second language is active". A switched-off feature's badge (`feature-off-widget-badge.md`) wins over it.
- Panel, under Content type: one amber line (`_sdWidgetSetupLine()`), e.g. "No second language is active: this widget draws nothing." with a link: Languages, Bookings (Bookable services card), Integrations (Google Reviews card) through `pg_sw_feature_setting_links()`, for a person who may open that Settings category; Product groups (`view_product_groups.php`) for a person who may manage the shop.
- Nothing while it is set up. The Google Reviews panel's grey sentence, the same in every state, is gone; a kind with no explanation draws no empty info row.
- The Order Form's Product group select repaints panel and canvas once saved (`data-sw-cfg-repaint="canvas"`).

## What does the site do?
- Unchanged: no server guard moved. Booking still prints "No service can be booked online yet.", the Order Form a form with no products, the other two nothing. Placing a widget sets nothing up.

## Why?
- #15191 (PR #15219): the four drew nothing, or only a dead line, on the site while the designer said nothing or showed a grey line that read the same in every state. On the canvas they drew their sample content, so nothing looked wrong.
