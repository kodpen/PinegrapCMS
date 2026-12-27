---
name: assistant-card-made-document
description: The document an applied change made (invoice, delivery note, quote's invoice draft, new quote) kept with the change and linked from its card; what the decided line says and how it wraps
---

## How does an applied card name the document it made?
- `includes/workspace/change_made.php` is the one place, for a change alone and for a chain's step: `ws_change_made_by()` reads what the write answered with (`made` with whatever its writer adds, or a quote's `invoice_id`), `ws_change_made_keep()` keeps it as `made` in the change's `snapshot`, `ws_change_made()` reads it back (a chain keeps its own under `chain.made`; a new `erp_quote` is its own record).
- `ws_changes_map()` gives the card `made` (`text`, `url`). Before, an applied invoice and an applied delivery note of one order read as two equal lines (#21840).
- A change applied before this keeps none: its card says what was done, without a link.

## Who sees the number?
- `ws_change_made_shown()` takes the name from `ws_refs_resolve()` for the reader: the number and the address with the ERP right, the kind's word alone without it. A document that is gone is not named.

## What does the decided line say?
- `<what was done> · <record> · Applied by … · <time> · <document>`. The first part (`did` of `ws_talk_change_card()`, the action's label) stands only where the record does not tell it: not for update, create, draft, bulk or run.
- The same card is drawn in every assistant window by `pg_assistant_cards.js`; under a channel's answer `workspace.js` draws its own, with the same link.

## How does the line wrap?
- `line()` of `pg_assistant_ask.js`: icon, ONE span holding the sentence and its links, the arrow. The line itself never wraps, so the icon cannot stand alone above its sentence (#21853).
- Every dot, in the sentence and before a link, is held to the word before it by a no-break space: it may end a line, never begin one. A new way goes into the span, not beside it.

Test: `tests/assistant_card_made_test.php`.
