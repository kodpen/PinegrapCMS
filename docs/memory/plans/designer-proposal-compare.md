---
name: designer-proposal-compare
description: Plan (owner 2026-12-13, opened the same day): an Assistant proposal opens in the Compare window as Now against After, Look and Code, and is applied from there; steps AC1-AC5
priority: 6
---

## What is asked?
- Owner (2026-12-13, agent channel message 2105, `workflow/decisions-made-product-225.md`): when the designer's agent changes a part of a page, asked in a channel or in the Assistant tab, the Compare window shows now against after, Look and Code together; a button opens it; accepting applies the change to the page.
- First for after the launch ("lansman sonrasına kalabilir ama planı şimdi yazalım"), then opened by him the same day on hearing its size (message 2108): "kaç adım ki? 10 dan az sa hemen yapabiliriz beta ile". Five steps: given out now, by the Beta coordinator.

## What is there today?
- A proposal's card on the Assistant tab lists its operations in words and has Apply (`apply()`, `applyToPage()` in `assets/js/designer_ai.js`; the server applies in `ai_apply` / `ai_apply_page`). What the page will look like is seen only after Apply, and taken back with Ctrl+Z (`designer/designer-assistant-overview.md`).
- The Compare window (`designer/designer-compare-look-tab.md`) lays two sides over each other: `now`, `live` or `rev:<no>`, with Look, Code and "What changed". It has no side for a tree that is not stored anywhere.
- A proposal an agent leaves from a channel or over the API lands on the same cards (`designer/designer-assistant-site-api.md`).

## How is it put together?
- The card: a quiet button "Compare" beside Apply, on every card that has Apply or "Apply again". Apply stays the card's one accent button.
- The window is Compare as it is, titled "Compare the proposal" with the page's name. Left "Now", "as it is in the designer" (a page not on the canvas: "as it is saved"); right "After", "with the proposal applied". Look with Slider, Side by side, Desktop and Phone; Code; "What changed" beside them. No side choosers, no "Load this revision".
- A proposal that changes the page's or the design's details shows them as the first rows of "What changed": the field's name, before and after.
- The foot: "N changes between the page now and the proposal.", then Close and Apply (the accent). Apply is the card's own Apply and closes the window; the card then reads as after its own Apply.
- States: the proposal cannot be applied to the page as it is: the Now picture alone, the reason Apply would give, Apply off. It changes nothing: "The proposal changes nothing on this page.", Apply off. Under 768 px as Compare: the slider alone.
- Compare writes nothing; view mode may open it and finds Apply off.

## Which rules hold?
- Nothing is written without a person, and After is never built in the browser: it is the tree the server's own apply would give, asked for without writing (`designer/designer-assistant-overview.md`).
- The checks stay on the card; the window draws pictures only, in the sandboxed frames Compare has.
- Steps and their files: `designer-proposal-compare-steps.md`.
