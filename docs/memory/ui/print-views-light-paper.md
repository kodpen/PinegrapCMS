---
name: print-views-light-paper
description: The order print view and packing slip force the light theme, carry their own title and the store icon; the packing slip's address lines; the campaign popups' title and icon
---

## Why did the order print view print dark?
- `print_order.php` prints the panel head (`output_header_secure()`): its head script copies the stored panel theme onto `<html data-bs-theme>` and `backend.src.js` `setTheme()` applies it again on `DOMContentLoaded`. The view's own `@layer custom` style set no body colour, and the Bootstrap 6 dist has no print rule for the theme. Any other panel screen: `panel-printed-pages.md`.
- In the dark theme the page was the dark body with light text; with background graphics off Chromium only darkens the text to mid grey, so it printed faint, and with them on the page printed black. The `#333` rules nearly vanished.

## How is it forced light now?
- Both print views (`print_order.php`, `print_packing_slip.php`) print an inline script right after the header that sets `data-bs-theme="light"` on `<html>` at once and again in a `DOMContentLoaded` listener. `backend.src.js` is a synchronous head script, so its listener is registered first and this one runs after it.
- The script never writes `localStorage`: the panel keeps the stored choice on every other screen.
- `print_packing_slip.php` also keeps its own white body and black text.

## Window title and icon?
- Both print views still pass `'icon' => 'store'`, no longer read: signed in they show the Dashboard tile (`panel-favicon.md`).
- `print_packing_slip.php` passes `'title' => lang('Packing Slip')`. It used to echo a second `<title>` inside `<body>`; `document.title` reads the first one, so the window read "Pinegrap <version> | host".
- The two `send_email_campaign.php` screens (progress and finished) were titled `lang('Modify Pages')` with the page icon; they use `lang('Send E-mail Campaign')` and the `campaign` icon.

## Which labels of the order print view are translated?
- The fax label, the gift card table (Code, Amount, Recipient Email, From Name, Message, Delivery Date) as `lang('X') . ':'`, and the ship-to address type through `pg_order_view_address_type()` (`includes/fn/order_view.php`), as the order view does.

## What does the packing slip's address print?
- The recipient's district (`ship_tos.district`, read behind `pg_ship_to_district_ready()`) before the city, as the order screen does; the country through `pg_order_view_country()` (name, not the stored `TR`) for the recipient and the shop.
- ", state" only when the state is not empty, for both addresses: it printed "City,  Zip". Pinned by `tests/packing_slip_address_test.php`.

## Which day does the packing slip name?
- The buyer's Requested Arrival Date, and the Delivery Date beside it when it is another day, as after staff moved it (`pg_pick_slip_days()`, #20255). Without a day asked for, none: the delivery date is then the checkout's estimate. Before, whoever packed or drove read no day.

## How does Print Order fit a phone?
- The billing, shipping and customer columns stand under each other up to 600 px, and the items scroll in a box of their own (`.print-order-items`), both only on screen: paper keeps its columns (PR #18934). An order with a recipient was 77 px wider than a 390 px phone.

## How is it checked?
- `tests/print_views_theme_test.php` pins the script, the titles, the icons and the labels (#2659). Not checked by a unit test: the printed result itself.

Related: docs/memory/ui/panel-printed-pages.md, docs/memory/ui/dark-theme-fixed-fills.md, docs/memory/ui/panel-css-tokens.md
