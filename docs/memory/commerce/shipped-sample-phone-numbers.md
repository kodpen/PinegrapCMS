---
name: shipped-sample-phone-numbers
description: The sample telephone numbers of the shipped design templates (+90 555 000 .. ..), how they take the shop country's calling code everywhere on a new site, which writings are read
module: country_words
---

## Which sample numbers do the shipped templates hold?
- `+90 555 000 .. ..`, `+90 555 111 11 11` and `+90 212 555 01 ..`, with spaces in a text and without in a `tel:` link. Two news templates hold American ones, `(303) 555-0142` and `(518) 555-....`, which stay.
- A new template writes its number in one of these shapes: `tests/country_words_test.php` refuses another writing in a template or in a language's text.

## When do they change?
- When a shipped template is opened for a site whose country is known and is not Turkey (`pg_design_template_for_store()`): the calling code is swapped, the rest stays, so a US shop reads `+1 555 000 00 00`.
- Everywhere in the template: a whole text, a line of the receipt e-mail that holds it after an address or in a sentence, a link, the `phone` of a sample record. Only whole texts were changed before, so a receipt kept +90 under a footer with +49 (#20268).
- Never a number a shop typed: only these shapes, only in the shipped files. A template made from a design is not read through it.

## What does not follow the country?
- The visual editor's own blocks and preview samples (`style_designer.src.js`, `style_designer_blocks_*.js`, `designer_preview_render.php`).

Related: docs/memory/commerce/four-tax-countries-hunt.md
