---
name: site-keeper-later-shape
description: Site keeper in later versions (roadmap, not given out): modes on one switch, the face for visiting shopping assistants, the duties named for later; what each needs from today's design
---

## What is this file?
- Owner (2026-12-31, `workflow/decisions-made-product-493.md`): the picture of later versions, drawn so that today's work needs no table rebuilt. It has no steps: nothing here is given out until the owner opens it (`workflow/after-launch-roadmap.md`).
- The shapes are the architect's proposal (2026-12-31); the plan settles them.

## What are the modes?
- Owner: one sliding switch, on the dashboard too: Off, Event watcher, Editor, Site expert. The choice says what the keeper may do.
- A mode is a ceiling over the one permission. The person still picks the duties; the mode lowers how far any of them goes. The order follows the harm of a mistake: Event watcher reads and reports, Editor writes and publishes what a visitor reads, Site expert also changes the look and the selling.
- Down holds at once and asks nobody; a duty above the mode sleeps, it is not deleted. Up is a wider permission: the difference is shown and a person who holds the rights allows it.
- Owner: in a chat the keeper may ask for a larger mode for a job, explaining the mode. The card offers "once for this job" first and the larger mode beside it. A run with nobody there asks nothing: its line names the mode it lacked.
- Never: the keeper raising its own mode, or words read from outside leading to a request.

## What do the modes need from today's design?
- One gate: every question of a keeper's job passes `ws_assist_gate()`, and `ws_keeper_gate_level()` already lets the site's settings lower and never raise. A mode is one more input that lowers, read from the keeper's row at every question as a pause is.
- Storage: one column on `ws_site_keepers`, added by its own step then. The stored plan keeps its shape and its `v`.
- A mode is a list in code, area key to highest level (`workspace/workspace-flows-assist-area-keys.md`); a new area is placed in it as a new tool is placed at the gate.

## What is the face for visiting shopping assistants?
- Owner: when selling to AI assistants comes, the keeper is the assistant there that helps them.
- A switch of its own and no fifth mode: the mode says what the keeper may change, this says whom it answers.
- Narrow: it reads what a signed-out visitor may see of the catalogue and changes nothing. A price or a discount always comes from the site's own code. Price, stock and delivery are answered by the storefront API's data, never by a model. It has a ceiling a day of its own.
- A visiting assistant's words are words from outside: the run is marked as any run that read them.

## What does that face need from today's design?
- The storefront API and its bindings (`storefront-api-agentic-commerce.md`) stay the one way a buyer's assistant reads and buys; the keeper is never a second way to a price or an order.
- The wake by a site event, the mark of outside words and the entry's `reads` exist. A new field of a duty's entry comes with a new `v`, which the reader takes beside 1.

## Which duties did the owner name for later?
- Deciding on a winter look, preparing the site for summer and festivals, comparing prices with competitors, suggesting products by what an audience looked at (`store-viewed-together-order.md`).
- They come as duties under the top mode. A price changes only by its tier 3 name, as today (`product.update.price`); an outside source is one a person ticked; a new tool is an MCP server switched on in the permission (`site-keeper-ahead.md`).

Related: docs/memory/plans/site-keeper-permission.md, docs/memory/workspace/site-keeper-gate.md, docs/memory/workspace/site-keeper-row.md
