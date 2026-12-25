---
name: design-template-boutique
description: Boutique template: gift cards in the shop and Google reviews (1.3.0), the theme pass and its block family (1.3.1); 1.4.0 put its pages on the family
---

## What did 1.3.0 add?
- A Gift Cards group (`gift_cards`, under Boutique, `sort_order` 5) with two gift card products, `PGB-5001` and `PGB-5002`, made with `'gift_card'` ([[design-templates-catalog-and-look]]); picture `bq-gifts-gift-card.jpg` for the group and both cards.
- It is not in `$categories`, so the header menu keeps its four categories; the footer's Shop list links it, and the Gift Guide shows it as its fourth tab, "A gift card" (widget `gift_cards`, `$card_gift`).
- `features`: `forms`, `commerce`; Publish switches on those that are off ([[design-template-features]]).

## Why do the gift cards carry the catalog's shared Details lines?
- `_pg_tpl_catalog()` writes one `details` list for every product of a catalog, so the cards also say "Gift-wrapped for free" and "Easy returns if you change your mind.". A per-product list would change the shared function, outside a template step; the operator edits the card's Details tab.

## Where are the Google reviews?
- Home page, between Eyewear & Watches and From the Journal (kept in 1.4.0): a wrapper `div` named "Google Reviews" holding only the `google_reviews` widget, whose own tree is the whole section (heading "Reviews on Google", rating, cards, Google's attribution) under `has_reviews`.
- The boutique has no sample testimonials, so nothing stands there until the Places key and Place ID are saved and Google returns reviews; the installer preview leaves it out ([[google-reviews-widget]]).

## What happens to sites made from an older version?
- Nothing: an installed design is never changed. Opening the template again makes the Gift Cards group, as it is not there yet.

## What did 1.3.1 change (boutique-1)?
- Its block family `boutique-` ([[designer-blocks-boutique]]); the pages were unchanged then. 1.4.0 (`boutique-2`) placed it on the home and the gift guide, with motion: [[design-template-boutique-pages]].
- Theme: the conversation page's "We opened an account for you" note went from `alert-light border` (a fixed light grey) to `alert-secondary`, as Store's. No button carried `rounded-pill`, so Elegant and Pill already differ.
- Kept on purpose: the stars' `text-warning` (rating in words beside them), the sent notice's `alert-success` and a held comment's `text-danger-emphasis` (status), the story band's `data-bs-theme="dark"` on `bg-body text-body`, the e-mails' inline colours (a mail client reads no theme).
- Opened on the sandbox (`design_preview.php?template=pinegrap-boutique&page=<key>&look=&palette=&still=1`, dark by `data-bs-theme` on `<html>`): home, lookbook, gift_guide, about, contact, newsletter, blog, search in rosewood, plum, burgundy × elegant, pill × light, dark at 1440 and 390 px; `pg_contrast.js` found no text under its minimum, no sideways scroll, no PHP message. The other pages answer 404 there.

## Which tests cover it?
- `tests/design_template_boutique_test.php`: the group and its gift card columns, the tab and the footer link, the Google Reviews widget through `tests/helpers/template_threads.php`, the features and the version; `test_boutique_follows_the_theme` (no fixed-colour note, surface or pill button; no family rule in the User Styles).
