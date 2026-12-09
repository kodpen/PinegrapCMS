---
name: side-stripe-recipes
description: Looks of the side-stripe plan in words: a chosen item, a card of a kind and a state badge without a coloured bar on the left edge, and the quotation line that stays
---

## What holds for all three?
- Parts come from the Design examples screen (`design_examples.php`) and keep `ui/screen-composition-rules.md`; no step waits for a drawing (`workflow/screen-described-in-plan.md`).
- The card or row keeps its size, padding and corner radius: where the bar took 2 to 4 px of the left edge, the content does not move. Colours are tokens, never literals.
- No look says its meaning by colour alone.

## Chosen item (a note in a list, a channel or a person in the side list, a settings link)
- The item's surface takes a light fill of the accent colour (the token the kit's chosen rows use) and a 1 px frame in the accent colour on all four sides, on the item's own radius. A side list's link without a frame of its own takes the fill alone and the heavier weight of its name.
- Hover stays the quiet fill; the chosen fill is stronger than hover in dark and in light.
- The chosen item carries `aria-current="true"` (`page` for a link to a screen).

## Card of a kind (a decision, a shared note, a link preview, a tagged message, a pinned or an open bar, a check-in)
- A plain card: the surface, the 1 px border in the border colour, the radius of the cards around it. Nothing on its left edge.
- Its head starts with a 28 px icon tile in the kind's light colour holding the kind's icon, then a short label naming the kind in the kind's text colour ("Decision", "Shared note"), the title under or beside it as today.
- A bar across a list's top (pinned, open) is a full-width strip with the quiet fill and the icon first; no frame on one side alone.

## State badge (urgent, high, unread, open, a status line of a message)
- Beside the title: the kit's small badge with the state's word on the state's light colour ("Urgent" on the danger tint, "High" on the warning tint). Where there is no room for a word (a calendar's small task, a board card in a narrow column) an 8 px dot in the state's colour before the title, with the word as the item's accessible name and its tooltip.
- Unread is the bolder title and the accent dot before it, as the channel list already shows unread.
- A message's status line is a line of quiet text with its icon first, no edge.

## Quotation line (stays)
- A quoted or forwarded message, a block quote of a document, a mail signature: a 2 px line in the border colour on the inline-start edge, square ends, no radius on the block. Never the accent or a state colour: the guest page's quote and reply take the border colour too.
