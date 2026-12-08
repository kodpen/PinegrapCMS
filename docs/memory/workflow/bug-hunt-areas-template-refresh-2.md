---
name: bug-hunt-areas-template-refresh-2
description: Bug hunt of template refresh TR23–TR46 (eight sector templates), 2026-12-08, #14234: three faults fixed, issues #14245 and #14247, what read clean on a sandbox
---

## What was looked at?
- The template-refresh changes of brewery (#13479), campsite (#13483), carrental (#13487), construction (#13500), events (#13501), florist (#13499), homeservices (#13505) and zoo (#13492): their files under `includes/design_templates/` and their tests.
- On a sandbox: the eight templates installed from PHP CLI (`pg_design_template_install()` with the editor's starter trees read from `StyleDesigner.starterTree()` in `add_system_style.php`), every one of their 466 pages fetched for unfilled `{{…}}` placeholders, links to pages that do not exist, PHP warnings and English left on the Turkish site; the changed pages shot at 1,440 and 390 px, light and dark (`data-bs-theme="dark"` set on `<html>`: the site does not follow the browser's setting).

## What was fixed in #14234?
- Campsite (Getting Here) and Car Rental (Locations): the Map of places search box gave its id in `_attrs`, which the site never prints (`_render_extra_attrs()`), so its label named nothing. The id is the node's `id` prop; tests check that every label's `for` names a node's `id` prop. Versions 2.1.1.
- Zoo shop: every card of the ticket, membership, adoption and gift listings showed the sample card's fixed line, so Gift to Animal Care read as the field projects' gift. The line is bound to `__description` (a `div`, the token is rich text). Version 1.1.1.
- Zoo: the catalog-wide Details lines spoke only of the gate, the membership desk and the adoption pack; a fourth line speaks of the conservation gifts.

## What became an issue?
- #14245: the same `_attrs` id in 13 other templates; on the Mobile App Developer home the "Pick an app" labels choose nothing, as the hidden radios have no id.
- #14247: `calendar_view`, `calendar_event_view`, `catalog_listing` and `wishlist` still draw on the site with Calendars or the shop switched off.

## What read clean?
- Brewery calendar and event page (empty month, unknown event), the home's Google reviews (nothing drawn without a key), construction and homeservices `book_online` (empty state, dark), events and zoo calendars, the campsite and car rental place forms and their staff links, florist Favourites and My Account, product reviews of florist and zoo, the zoo gifts as donations (never shipped), the florist gift card e-mail's `^^amount^^` (a bare number).
- The calendar's month grid scrolls sideways at 390 px inside its own `table-responsive`; that is the widget's.

## What was left, and why?
- A template's footer links to shop pages (florist Favourites, zoo Give to Conservation) are decided when the template opens (`$shop_on`); on a shop-off site whose Publish switches the shop on they stay out. That is how every refreshed template does it (`designer/design-template-market-reviews-favourites.md`).
- The zoo product page's breadcrumb starts at Buy Tickets for every product, as its test pins.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/design-template-refresh-rules.md
