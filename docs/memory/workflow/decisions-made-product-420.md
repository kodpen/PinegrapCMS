---
name: decisions-made-product-420
description: Decisions made, product part 420 (2026-12-28): the Messages element on a page itself: when a shown message is used up, a classic form region's box beside it, pages saved before mended by the update
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-419.md`.

## What was found? (#22508, #22513)
- The server never wrote the placeholder of a Messages element that stands on the page itself: a save drew the element from the session of whoever saved. A notice pending for the editor was stored in the page for every visitor to read, and a visitor's own messages never appeared there.
- With the placeholder written, two older rules began to show, and pages saved before keep their stored body.

## When is a message the page's element has shown used up? (architect, 2026-12-28)
- At the end of the request, never where the element is filled: the placeholder is filled before the regions and widgets are drawn, and a form of the same page still needs its marks and the values the visitor typed.
- For each form entry the element showed and that is still there, the messages it showed go: the fields' error marks and sentences, the notices, the warnings. The typed values stay: the element on a page shows every form's messages and owns none of the forms. A form that draws itself removes its entry as before.
- Nothing is shown or used up where a widget's Messages element is held back: an e-mail, the editor's Preview, the SEO pass, the search index, any draw the visitor does not see.
- Before: the placeholder only read, so an error of a form the page does not draw stood on every view until that form was drawn.

## Who prints a form's messages when the page holds both the element and a classic form region? (architect, 2026-12-28)
- Once, as the widgets do (`designer/widget-own-boxes-once.md`): the region leaves out of its own box what the page's element has printed in this request. The marks under the fields stay. A message that arises after the element was filled, by a region that checks while it draws, is printed by that region as before.

## What becomes of the pages saved before? (architect, 2026-12-28)
- The update mends them itself: an operator does not read a note, and an editor's notice stands before every visitor meanwhile.
- A data step in a PR of its own after #22513: only the pages whose tree holds a Messages element on the page itself, each drawn again as a save without a change would (the rebuild's own draw, `designer/page-html-rebuild.md`: pending messages set aside, an equal body not written), in bounded pieces, safe to run twice.
- If the step misses the cut of 2026.11.0, that version's release note names "Save and rebuild page HTML" and the step comes with the next version.

Related: docs/memory/designer/messages-node-settings.md, docs/memory/core/page-messages-defuse.md, docs/memory/designer/page-html-rebuild.md
