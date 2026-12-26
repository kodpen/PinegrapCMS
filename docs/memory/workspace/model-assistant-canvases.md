---
name: model-assistant-canvases
description: A model assistant on the open Artifact Canvas, in the Studio, on the dashboard's Assistant card and on the card that starts a flow: what it is given there, what it is refused
module: designer_ai_permission, assistant_panel
---

## Where does a model assistant work beside its talk?
- On the Artifact Canvas's Assistant tab, the Studio's Assistant tab, the dashboard's Assistant card and the card that starts a flow: each reads `ws_talk_assistants()`, as the Assistant column does (`talk-assistants-list.md`, #21330). A site with no assistant that passed its test asks no query more.
- It runs Pinegrap AI's loop with the same tools and refusals: the open canvas alone, steps the person can undo, a page change as a proposal.

## What does it need in the Studio?
- Its own application must hold `design:read` and `design:write` (`pg_assistant_permission_app()`). A lacking one is given from the Studio's picker, as Claude's and Pinegrap AI's is, by the same people and through `pg_assistant_permission_give()` (`assistant-permission-card.md`); a closed application is not given any there.
- `@handle` at the start of a request chooses it (`namedAgent()` in `designer_ai.js`). A proposal is stored under its own tag, not under Pinegrap AI's.

## What of an assistant whose model reads no pictures?
- `ws_model_test_passed('model:<id>', 'pictures')` decides, on the server (`ws_ai_vision()`): no picture is sent, no picture work offered. The Artifact Canvas's tab says so under the scope: "This assistant is shown no pictures: it knows the canvas by the list of its layers."

## Who may draw in 3D?
- Whoever draws, the server asks for Pinegrap Premium; the assistant is told the reason to pass on.

## What if a provider cuts an answer off or writes broken JSON?
- `finish_reason` `length`: the last call of that turn is not run, whatever its JSON looks like (a cut call can still read as whole); the model is told to make it again, smaller. Broken arguments are not run either. Canvas and page stay as they were before that step.

## What if it is closed while it answers?
- Its rights are asked again at every step: switched off or removed, the request fails with the reason. Canvas steps and page changes prepared earlier in the same answer are not applied either, as they arrive only with the answer.

Related: docs/memory/workspace/talk-assistants-list.md, docs/memory/workspace/model-assistants.md
