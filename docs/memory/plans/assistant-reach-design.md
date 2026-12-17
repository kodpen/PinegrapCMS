---
name: assistant-reach-design
description: Plan assistant-reach, step AR1: a page's content or design asked in the panel's or the Workspace's talk runs as the Studio's request; its card with Apply, Open in the Studio, Dismiss, Take back
---

## What is asked, and by whom?
- In the panel's and the Workspace's talk a person asks for a change of a page's content or of its design ("shorten the hero's text on Home", "make the prices table three columns"). The page is the one tagged in the words, or the one the talk is asked about.
- Only a person who may use the Studio's Assistant tab (a full designer, `pg_design_ai_editor_config()`). Anybody else is answered in words: "Changing a page's content this way needs the Page design permission."
- No page named and none asked about: the assistant asks which page, it never picks one.

## How does it run?
- The assistant starts the Studio's own request for that page with the scope "Page" (`pg_design_ai_ask()`'s road, as a request over the API runs with no Studio open): the same tools, operations, server checks and allowance. No second set of design tools is written for the talk.
- The request's work list is the talk's work list; Stop stops it.
- Its answer is the talk's line, as a request asked in the Studio writes it (`designer/assistant-page-conversation.md`).

## How is the card put together?
- The design proposal's card the talk already draws outside the Studio ("Design proposal · Home page", its summary rows), with the Studio card's lines: "4 changes on Home", a line a details operation, "Rewrites the whole page" where it does, the check's line, and "Not tried in a browser".
- Foot: "Apply" (fill), "Open in the Studio" (quiet), "Dismiss" (ghost, right); it wraps.
- "Apply" writes the saved page through `pg_design_ai_apply_to_page()`, the road the Workspace's card and the API take. A proposal with design details has no "Apply": its line says "Open the page in the Page Design Studio to apply it." (`designer/studio-assistant-details.md`).
- A page open in the Studio by anybody is not written under them: the refusal the API gives is the card's sentence.
- Applied: one quiet line "Applied · 11:33 · Take back"; "Take back" restores the page as it was before, as it does in the Studio. Dismissed: "Dismissed".
- "Apply all" does not count these cards as built: each is decided on its own card (`ui/assistant-panel-cards-all.md`).

## What must not be skipped?
- Search first: how a request over the API is started and answered without a Studio, every caller of `pg_design_ai_apply_to_page()`, and the card the talk draws for a design proposal today.
- The Studio's tab, its cards and their tests work as before.
- Tests of who may ask, of the refusals and of the card's state from a proposal's row, red first.

## Screen check?
- The panel's talk: a design request running, its card, Apply, Take back, a card with design details, the refusal for a person without the permission; the same talk in the Studio's tab; dark and light, 360 px.

Related: docs/memory/plans/assistant-reach.md, docs/memory/designer/designer-assistant-overview.md
