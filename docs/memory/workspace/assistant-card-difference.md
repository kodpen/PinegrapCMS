---
name: assistant-card-difference
description: A proposal card's long text before Apply (#21871): cut around the first difference, a changed link address or picture named, Compare fetched whole; a new offer as sentences (#21876)
---

## Where is a long value of a card cut?
- `ws_changes_map()` builds each row's `from` and `to` from the whole values (`includes/workspace/change_difference.php`): both sides are cut around the first difference, with "…" where text is left out. Before (#21871) each side was cut at its own 300th character, so a change further on showed two equal texts.

## What when only a link, a picture or a tag changed?
- A changed link address or picture stands in the row beside its words; where nothing but another tag changed, the row shows the markup around it. Always as text, never drawn as HTML.

## What does Compare open?
- The whole values with the changed words marked, asked of the server when it is pressed, so the card stays small. The answer is built for the reader by `ws_changes_map()`: what the card hides from them, Compare hides.

## How are a new offer's conditions and results written?
- With the sentences of the Offers screen (`_pg_offer_conditions_text()`, `_pg_offer_action_text()`), in the reader's language, never as keys and values (#21876). The status and the dates a new offer gets when nobody named them stand on its card too.

Related: docs/memory/ui/assistant-panel-cards.md, docs/memory/workspace/workspace-record-changes.md, docs/memory/workspace/workspace-flows-assist-diff.md
