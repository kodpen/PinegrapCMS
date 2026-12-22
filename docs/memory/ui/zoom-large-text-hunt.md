---
name: zoom-large-text-hunt
description: Bug hunt at 200 % zoom (640 × 360 px) and 24 px browser text: what was wrong, how to look at a page that way, the rem-against-px traps, what read clean
---

## How is a page looked at the way these people see it?
- Zoom 200 %: a 640 × 360 px window. Large text: Chromium started with `--blink-settings=defaultFontSize=24` in a 1,280 × 800 px window; setting `html { font-size }` from a script is not the same, a site's own rule beats it.
- The panel loads `backend.min.css`: run `php tools/build_css.php` before looking, `git checkout` the bundles after.

## Which layouts break at large text?
- Columns in rem inside a window rule in px. Media queries in px do not move with the text, so at 24 px the wide layout stays while its columns grow by half. View Order's line row (44 px, `1fr`, 8 + 11 + 7 rem) left the name 0 px and it stood one letter a line. Ask the box's own width in rem: `@container pg-order-box (max-width: 40rem)`.
- A px width around rem text: the main menu (256 px) and its drawer (280 px) cut "Page Design Studio" and three more. `--pg-rail-w-expanded` and `--pg-menu-drawer-w` are now the larger of the px and the rem size, held by a share of the window.
- A flex row of buttons with `nowrap` labels: Create Campaign's Design / Paste HTML / Plain text (`.pg-campaign-kinds`) wraps now.

## How is text sized in a box that stands on a visitor's page?
- `font-size: max(13px, .8125rem)`: the px keeps it readable on a design with a smaller root size, the rem follows the browser. The cookie notice (`pg_consent.css`) does this, and its card is `max(360px, 22.5rem)` wide.

## What about a menu in a low window?
- Floating UI's `flip` and `shift` keep a `strategy: 'fixed'` menu beside its button, not inside a 360 px high window. `pg_ui.js` (`menuInsideWindow`) moves it in and gives it a scroll when it is higher than the window; a menu whose button scrolled away leaves with it.

## What read clean?
- 640 × 360 and 24 px, English and Turkish: 25 panel screens without a sideways scroll; the list's selection bar; Refund, Cancel Order, Search and Changes dialogs; Site Settings; the notifications drawer; the file manager; a Workspace channel.
- 640 × 360: shop, filters, product, cart, checkout, booking request, account pages, forms, chat window, the store and salon headers.
- The month table of Calendars is wider than a 640 px window on purpose: it scrolls in its own box.

## What is left?
- #18000 checkout quantity, #18002 store template header, #18003 site chat in px, #18004 Calendars' View and Status fields: their files were held by other PRs.
- A Turkish menu label longer than 320 px at 24 px text ("Sayfa Tasarım Stüdyosu") still ends in "…": the menu takes at most a quarter of the window.
