---
name: designer-proposal-compare-channel
description: "Compare in the designer" on a proposal line in a Workspace channel (#15387): the link, the Studio opening on the card with Compare open, a page somebody else has open
---

## What does "Compare in the designer" do?
- On a page change an agent proposes in a Workspace channel (the "Page change Claude proposes" box), it opens the Page Design Studio on that page in a new window, with the Assistant tab on the proposal's card and the Compare window open (#15387; the feature as a whole: `designer-proposal-compare.md`). Opening it applies nothing; Apply is the window's or the card's.
- It stands beside "Preview in the editor" as a ghost button; Apply to the page stays the box's one filled button.
- No picture in the channel and no apply from the channel: the window lives in the Studio (`designer-proposal-compare.md`, "What was left out?").

## Which lines have it?
- An open (`pending`) page proposal the viewer may open (`can_open`): no shared component (it opens alone), no picture (Place), nothing applied, dismissed or stale. One rule: `pg_design_ai_ws_compare_url()`, sent as `compare_url` by `pg_design_ai_proposals_map()`; the line draws it in `designNode()` (`assets/js/workspace.js`).

## What does the link carry?
- The proposal's `edit_url` plus `&ai_compare=1`. The Studio reads it as `sdDesign.ai.compare` (`pg_design_ai_editor_config()`) beside `proposal` (`ai_proposal`). The API answers the same link as a full address, and it opens without an assistant set up: `api/design-proposal-compare-url.md`.
- With `compare`, `openProposalFromLink()` (`assets/js/designer_ai.js`) no longer puts the proposal on the canvas: it draws the tab, scrolls the card into sight and calls `compare(proposal)` through `compareFromLink()`. Without it the old link still applies on the canvas.

## How does the card get into the tab?
- A channel's request (no `page_id`) is not among the tab's own: the tab lists the person's talk (`assistant-page-conversation.md`). Every `ai_state` read sends `proposal_id` (`linkedId()`); the server adds the proposal's request with `pg_design_ai_linked_request()` (designers only; the proposal's page, or a request for the whole site) through `pg_design_ai_with_linked()`: once, marked `linked`, drawn after the talk's lines (`listTalk()`).
- Who does not read the channel gets the card without the request's words (`studio-assistant-calls.md`).
- "Show earlier" never counts the linked card (`PgDesignerAIList.oldest` skips `linked`), or an old channel request would make the list skip the requests between.

## What if somebody else has the page open?
- The Studio opens in view mode, as for any held page. Compare waits for the page lock's first answer (bridge `lockKnown()`, at most 5 s) before it opens.
- The window's Apply is off with the held card's sentence "Open in another editor: apply it once it is free" when another person's tab holds the page (bridge `heldElsewhere()`); the person's own other tab keeps the view-mode sentence "Take it over first". The card's Apply toasts the same sentence. One rule: `PgDesignerAICompare.off()` (view_only, held, other_page, refused, unchanged).

## Where are the tests?
- `tests/designer_ai_compare_channel_test.php`: the link rule (the API's too), what was left out, the linked request's place, "Show earlier" leaving it out, `off()`, and the channel button, the server's words and the Studio's compare path in the source.

Related: docs/memory/designer/designer-proposal-compare.md, docs/memory/designer/designer-proposal-compare-card.md, docs/memory/designer/designer-compare-given-side.md, docs/memory/designer/designer-collab-locking.md
