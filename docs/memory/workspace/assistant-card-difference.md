---
name: assistant-card-difference
description: A proposal card's long text before Apply (#21871): cut around the first difference, a changed link or picture named, Compare fetched whole; a new offer as sentences (#21876)
---

## Where is a long value of a card cut?
- Around the first difference, on both sides, with "…" where text is left out. Before (#21871, PR #21886) each side was cut at its own 300th character, so a change further on showed two equal texts.
- `ws_change_pair_show()` (`includes/workspace/change_difference.php`) builds both sides of every kind with a long text, and every place that tells a change asks it: `ws_changes_map()` (the talk's card, a channel answer), the Site API's `from_shown` / `to_shown`, the card told to the assistant, the bulk sample, a quick edit, a scheduled change, the decision's line. A new place asks it too; it never cuts a side alone.

## What when only a link, a picture or a tag changed?
- The words a person reads are compared first. A link's address or a picture's source that changed stands beside its words: "our offers (/new)", "Mug [b.jpg]". Where nothing but another tag or attribute changed, the row is the markup.
- Always as text, never drawn as HTML.

## What does Compare open?
- `ws_change_compare` (action, the change's id) answers the whole values with what differs marked, so the card's payload stays small. Words changed together with tags give a second row, "Description (HTML)". A text over 60,000 characters is cut; two texts too far apart to compare word by word are marked as one block.
- `ws_change_compare()` asks what the card asks: the channel or the task may be read, the answer is not deleted, the record is not hidden from the reader. It reads the row through `ws_changes_map()`: what the card hides, Compare hides.
- The window opens at the first mark, so a long text needs no search on a phone. The words keep the ink of the text and only the ground is toned: tone on tone read 2.7:1 in light.
- `$uncut` of `ws_changes_map()` tells the two apart; a loop variable of the same name once cut Compare as well.
- In a channel "Compare" stands under the rows only when a value was cut.

## How are a new offer's conditions and results written?
- With the sentences of the Offers screen, in the reader's language (`includes/workspace/change_offer_words.php`), before "type discount_order, percentage 10" (#21876). A row the sentences do not know is said as it was sent. A contact group is named only to a reader who reaches it.
- What nobody named stands on the card too: "every order" when it has no condition, the status, the start "The day it is applied", "No end date".
- The row's label is "Offer Conditions": "Conditions" is the ski resort's snow report in the Turkish file.
- The other kind with such rows, an assistant's own plan, is told a step a line.

Related: docs/memory/ui/assistant-panel-cards.md, docs/memory/workspace/workspace-record-changes.md, docs/memory/workspace/workspace-flows-assist-diff.md
