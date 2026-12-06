---
name: design-template-bookshop
description: Bookshop template 1.5.0: gift card products (1.4.0, TR10), the home page's Google reviews, its features; 1.4.1 theme pass; 1.5.0 pages on its block family
---

## What did 1.4.0 add?
- A Gift Cards group (`gift_cards`, under Bookshop, `sort_order` 5) with two gift card products, `PGK-5001` "Bookshop Gift Card" and `PGK-5002` "Book Lover's Gift Card", made with `'gift_card'` ([[design-templates-catalog-and-look]]); picture `bk-cards-gift.jpg`.
- It is not in `$categories`, so the header's category bar and the home page's tiles keep four; the gift card band's "Choose a gift card" (home, events, about), the shop page's category links and the footer's Shop list link it. The help center's gift card answer says it is sent by e-mail.
- `features`: `forms`, `commerce`; Publish switches on those that are off ([[design-template-features]]).

## What did 1.4.1 change?
- The theme pass of the polishing round (`bookshop-1`): [[design-template-bookshop-theme]]. Its sector blocks are the Bookshop palette family ([[designer-blocks-bookshop]]); the pages place them in `bookshop-2`.

## What did 1.5.0 change?
- `bookshop-2`: the home, the Book Club page and motion on shop, product and events, on the Bookshop family: [[design-template-bookshop-pages]].

## Why is the old "Gift Card" product gone?
- `PGK-4003` in Cards & Gifts was a plain product called Gift Card, with no code and nothing sent: a buyer paid for a card the shop could not redeem. 1.4.0 drops it from the catalog; Cards & Gifts now says "Greeting cards, wrapping and small things for the desk."

## Where are the Google reviews?
- Home page, between Upcoming events and From the blog: a wrapper `div` named "Google Reviews" holding only the `google_reviews` widget, whose own tree is the whole section (the shelf-style header "Reviews on Google" with the rating, cards in the template's `card border-0 shadow-sm`, Google's attribution) under `has_reviews`.
- Nothing stands there until the Places key and Place ID are saved and Google returns reviews; the installer preview leaves it out ([[google-reviews-widget]]).

## What happens to sites made from an older version?
- Nothing: an installed design is never changed. Opening the template again makes the Gift Cards group, as it is not there yet; an old `PGK-4003` stays as the operator has it.

## Which tests cover it?
- `tests/design_template_bookshop_test.php`: the group and its gift card columns, no gift card outside it, the band, shop and footer links, the Google Reviews widget through `tests/helpers/template_threads.php`, the features and the version.
