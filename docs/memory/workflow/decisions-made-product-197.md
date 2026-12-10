---
name: decisions-made-product-197
description: Decisions made, product part 197 (2026-12-10): the coloured bar on the left edge of a card or a row leaves the panel, the Workspace and the designer's own screens
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-196.md`.

## Does a card or a row carry a coloured bar on its left edge? (owner, 2026-12-10, said to the architect directly)
- No. His words, with a picture of a chosen note in the Workspace's Notes list: "yazılım genelindeki: şu sol tarafı renkli borderlı tasarımları bitirmek istiyorum hoşuma gitmiyor … özellikle workspace de kararlarda vs. bolca var."
- Before: about seventy rules in seven stylesheets drew a 2 to 4 px coloured bar on the left edge (`border-left`, `border-inline-start`, an inset `box-shadow`), half of them in `assets/css/backend.src.css`, twenty in `assets/css/style_designer.css`. The bar said three different things: this one is chosen, this card is of that kind, this item is urgent, unread or open.
- Shown the three meanings each with a look without the bar, and asked whether the plan is written with them, he said "Evet":
  - chosen: a light fill in the accent colour and a 1 px frame in it;
  - a card's kind: a plain framed card, the kind said by the small coloured icon tile and a short label in its head;
  - a state: a small badge with its word, or a dot, beside the title.
- Why it holds beyond taste: a bar says its meaning by colour alone, which a reader who does not tell the colours apart does not get; a word or an icon does.

## What stays?
- A quotation's thin grey line (a quoted or forwarded message, a block quote, a mail signature): a convention of text, not a coloured mark. It takes the border colour, never the accent or a state colour.
- The line that shows where a dragged tab or item lands, and a gap in the surface's own colour between two segments of a bar.
- What a site shows its visitors: the design templates and the site widgets' output are the site's design, not the panel's.

## What is still open?
- The accent edge of the shown row in the table lists, his decision of 2026-12-08 (`ui/list-table-modern-look.md`). The architect named it to him as part of this and proposed the fill alone; he has not answered. It stays as decided until he does.

## What is the architect's part, not his words?
- The three looks are drawn once on the Design examples screen and every place takes them from there.
- `tools/check_look.php` counts the bars per stylesheet with the baseline that may only fall, so a new one fails.
- The looks and what stays: `ui/no-side-stripe.md`; the count: `ui/no-side-stripe-count.md`.
