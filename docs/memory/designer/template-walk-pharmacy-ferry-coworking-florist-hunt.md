---
name: template-walk-pharmacy-ferry-coworking-florist-hunt
description: Bug hunt of the Pharmacy, Ferry, Coworking and Florist templates published on a site (2026-12-22): header room in Turkish, footer hours, page names, place names, Favourites title; what read clean
---

## Which area was it?
- The four templates opened from Page Design Studio on a sandbox, published and walked as a guest, a member and the staff, 1,440 and 390 px, light and dark; in Turkish and English, with the shop on and off, and opened a second time beside the first.

## What was fixed?
- Header from 1200 px: in Turkish the ferry's name was cut ("OUR ORGANİZATİ…") at every width, the florist's name was cut and its links wrapped below 1400 px, the coworking links fell under the name. The menu's own class (`pfy-nav`, `pcw-nav`, `pfl-nav`) sets smaller, closer links, the container has `flex-xl-wrap`; ferry and florist also take `.9375rem` links from 1400 px, the ferry's name `.04em` spacing below it. Coworking's name had no ellipsis on a phone.
- Coworking footer: the opening hours were a `div` in a `p`, so they fell under their icon in larger text. A contact line holds `span` only.
- Ferry: `request-a-booking` and `booking-request` had one Turkish address, so Publish numbered the record page `-2`. The form is `rezervasyon-talebi-gonder`.
- Ferry: news, sample messages and the sailing hint kept English place names in Turkish.
- Florist: the delivery band ran two sentences together.
- Pharmacy and Florist: Favourites had two `h1` (page header and widget).
- An installed design is not changed; the fixes reach a template opened from now on.

## What became an issue?
- #17757: the first Publish warns that comments are off on the reply e-mail page; the warning is wrong ([[comments-widget-save-warnings]]). `includes/fn/designer.php` and `widgets_comments.php` were held by open PRs.

## What was read and found clean?
- No PHP error, sideways scroll, broken picture, low contrast, dead link or unresolved token on any page of the four.
- Every form sent with its confirmation; record pages, My lists, the inbox, staff lists, the e-mail pages.
- Shop, cart, checkout, gift card, renewing subscription, favourites; booking and the calendar; maps with directions.
- A second opening beside the first: its pages get `-2`, its links stay inside the copy, products, calendar events and booking services are not made twice.

## What is left?
- With the shop off Publish switches it on (#13488).
- Bakery's Favourites page has the same double title.
- A guest who opens a coworking member page (`uyeler`, `kullanim-rehberi`) gets the classic `membership_entrance.php` screen, not the template's.

## What tests it?
- `tests/design_template_pharmacy_ferry_coworking_florist_test.php`.

Related: docs/memory/designer/template-publish-hunt.md, docs/memory/designer/design-template-fit.md
