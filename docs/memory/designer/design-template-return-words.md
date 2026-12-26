---
name: design-template-return-words
description: The design templates name no fixed number of return days: what their texts say instead, which numbers stay, the test that reads every template
module: designer
---

## Why does no template name a number of return days?
- A template's texts are copied into the page as plain text at the install, so they cannot follow the shop's return period ([[shop-return-period]]). Before, Boutique, Launch, Market, Store and Online Courses promised 14 or 30 days whatever the shop had set (#20693). The shop writes its own number.
- The refund's arrival has no number either: "once the parcel reaches us".

## What do they say instead?
- "Easy returns", "If you change your mind", "Send it back unworn": the words of the ready blocks and the checkout terms. The conditions stay (unused, in its box, less than a third of the course watched).
- A big figure needs a number: Boutique shows 6 "days open each week", Marketplace 1 "cart for every shop".
- The Marketplace answers an application "within two weeks" on every page; My Account said a week.

## Which times stay?
- A place given up a time before its own day (Events 30 days before the conference in full, Theatre two days, Photo four weeks, Travel six weeks, Brewery tours a day): a cancellation term, not a return period.
- The seven days of a trade-in offer, the florist's day to report wilted flowers, a repair's or a quote's time, "Lowest price of the last 30 days".

## What holds it?
- `tests/design_template_return_words_test.php` reads the `lang()` texts of every template line by line, so an answer is read with its question. A time that stays is listed in `_tpl_return_words_other_times()`; a text no longer there has to leave the list.

Related: docs/memory/designer/design-template-all-templates-rules.md, docs/memory/designer/design-template-sample-figures-words.md, docs/memory/designer/design-template-dark-screenshot.md
