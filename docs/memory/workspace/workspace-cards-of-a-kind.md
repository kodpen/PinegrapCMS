---
name: workspace-cards-of-a-kind
description: Workspace cards of a kind without the coloured left bar (SS2): icon tile and tone per card, the pin and open items strips, the guest page's quote lines
---

## How does a Workspace card of a kind look now?
- Owner (2026-12-10, `workflow/decisions-made-product-197.md`): no coloured bar on its left edge. Each card keeps its own 1 px frame, radius and size; the 3 px bar's extra width went into its left padding, so the text did not move.
- The head's icon sits in the kit's `.pg-icon-tile`; the tone class (`.pg-tone-*`) is on the card, so the tile takes it. The look is Design examples' "Card of a kind" (`ui/no-side-stripe.md`).

## Which tone has each card?
- `.ws-sa-card` (scheduled action, `scheduledCard()`): violet; paused amber, failed rose, done and cancelled gray (`SA_TONES` in `workspace.js`). The state's word stays in `.ws-sa-state`, so the tone never says it alone.
- `.ws-sm-card` (scheduled message, `scheduledMessageCard()`): blue; failed rose, with "Could not be posted" in its head.
- `.ws-link-card` (`ws_link_preview_card_html()`): blue `bi-link-45deg` tile, the words in `.ws-link-card-body`.
- `.ws-tag-card` (`ws_tag_card_html()`): blue, the record's icon (badge too) in the tile inside the head link.
- `.ws-nb-msg-card` (note group, `workspace_note_group_shares.js`): blue folder tile and its "Group of notes" label.
- `.ws-checkin` (`workspace_status.js`): teal tile with the raised hand.
- `.ws-task-delegate-with`: the agent's face stays first, no tile.

## What are the pin and open items lines?
- `.ws-pin-bar` and `.ws-open-bar` carry `.pg-kind-strip`: the quiet fill, no frame, the icon tile first (`kindTile()` in `workspace.js`). Pin amber; open items teal, amber when the first item waits for the reader, beside its "Waiting for you" badge.

## What did not change?
- The Decisions tab's cards had no bar already (`workspace-channel-panes.md`); `workspace_approval.css` had none.
- The guest page's `.pg-guest-quote` and `.pg-guest-reply` are quotation lines: 2 px in the border colour, square ends, no radius (they were 3 px in the primary colour).
- Left for the next steps: chosen items (SS3), states such as `.ws-msg-status`, `.ws-mail-unread`, `.pg-guest-task` (SS4).

Related: docs/memory/ui/no-side-stripe.md, docs/memory/workspace/workspace-link-preview-card.md, docs/memory/workspace/workspace-tag-card.md, docs/memory/workspace/channel-open-items-line.md
