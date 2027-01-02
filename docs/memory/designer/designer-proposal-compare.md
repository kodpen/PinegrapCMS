---
name: designer-proposal-compare
description: An Assistant proposal compared in the Compare window as Now against After before Apply (start file): the parts and their PRs, the rules, the owner's decision, which file holds what, what was left out
---

## What is it?
- A proposal of the Studio's Assistant, asked in the Assistant tab or left by an agent in a Workspace channel or over the API, opens in the Compare window: "Now" (the page as it is) against "After" (the proposal applied), Look and Code, with "What changed". The window's Apply is the card's own Apply.
- Built in five PRs: the After tree without writing (#15369), Compare's given side (#15373), "Compare" on the card and the window's Apply (#15380), "Compare in the designer" on a channel's proposal line (#15387), this close-out.

## Which decision binds it?
- Owner (2026-12-13, `workflow/decisions-made-product-225.md`): a proposal can be compared as now against after, Look and Code together, by a button; accepting there applies it to the page. Architect's settlement the same day: the button is "Compare" on the card beside Apply; accepting is the card's own Apply, so every refusal and Ctrl+Z stay as they are; a channel's proposal opens the same window by a link into the Studio.

## Which rules hold?
- Nothing is written without a person: opening Compare writes nothing; only Apply, the card's or the window's, applies.
- After is never built in the browser: it is the tree the server's own Apply would give, asked for without writing (`pg_design_ai_apply_plan()`), so a preview cannot differ from Apply.
- The checks stay on the card; the window draws pictures only, in Compare's sandboxed frames (no `allow-scripts`).
- Apply stays the card's one accent button; "Compare" is a quiet (ghost) button beside it.
- View mode may open the window and finds Apply off with the reason; a page held in another person's tab follows the held card's rule.

## How does the window read?
- Titled "Compare the proposal" with the page's name. Left "Now", "as it is in the designer" (a page not on the canvas: "as it is saved"); right "After", "with the proposal applied". Look with Slider, Side by side, Desktop and Phone; Code; "What changed". No side choosers, no "Load this revision". Under 768 px the slider alone.
- Details a proposal changes (page or design) are the first rows of "What changed": the field's name, before and after.
- Foot: "N changes between the page now and the proposal.", Close and Apply. Cannot be applied: the Now picture alone, Apply's own reason, Apply off. Over the foot, "Left out for safety: …" as on the card. Changes nothing: "The proposal changes nothing on this page.", Apply off.

## Which file holds each part?
- The preview actions `ai_preview` / `ai_preview_page`, the API dry run and the refusal codes: `designer-assistant-apply-preview.md`.
- A side handed to `_sdCompareOpen()` as a tree, its foot sentence and action button: `designer-compare-given-side.md`.
- The card's "Compare", which preview it asks, the window's Apply, the details rows, the two states: `designer-proposal-compare-card.md`.
- "Compare in the designer" in a channel, the `ai_compare=1` link, the linked card, a page somebody else has open: `designer-proposal-compare-channel.md`.
- The window itself (Look, slider, frames, foot): `designer-compare-look-tab.md`; the Assistant as a whole: `designer-assistant-overview.md`.
- The address the API gives a client for this window: `api/design-proposal-compare-url.md`.

## What was left out?
- No picture of the change in the channel and no apply from the channel: the window lives in the Studio.
- No second look for a set: each card compares its own page; Apply all stays as it is.
- An applied proposal against the page before it: History and "Compare with the live page" already do that.

Related: docs/memory/designer/designer-assistant-overview.md, docs/memory/designer/designer-compare-look-tab.md, docs/memory/workflow/decisions-made-product-225.md
