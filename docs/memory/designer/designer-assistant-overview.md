---
name: designer-assistant-overview
description: The Page Design Studio's Assistant as a whole (start file): the tab, the rules every part keeps, the owner's decisions, which file holds each part, what was left out
---

## What is it?
- The Studio's Assistant: the right column's third tab "Assistant" (`designer-assistant-tab.md`). A request has a scope (Selection, Page, Whole design); Claude or Pinegrap AI answers with proposals a person applies. Built by plan studio-assistant (closed by #15263).
- Code: `assets/js/designer_ai.js` (part `ai`), `designer_ai_check.js`, `includes/designer_ai*.php`, `includes/fn/designer_ai_*.php`.

## Which decisions bind it?
- Owner (2026-12-11, `workflow/decisions-made-product-204.md`): a tab of the side panel, not a card over the page, with checks, the Console, pictures, recipes, files and Context and the allowance as meters. The Console goes by permission; the month's allowance is the day's times the month's days.
- Owner (2026-12-11, `workflow/decisions-made-product-207.md`): a missing Page design permission is said and given where the assistant is chosen.
- Owner (2026-12-14, `workflow/decisions-made-product-233.md`): the tab shows the person's one talk with the assistant (`assistant-page-conversation.md`).

## Which rules does every part keep?
- Nothing is written without a person: every change, a page's details and a placed picture too, is a proposal applied by the screens' own save functions.
- Checks are scripts, not the model: the server's after every proposal, the browser's in the Preview frame of the person's own window. No browser runs on the server.
- What an assistant reads on a page (a comment, a record, a file's name) is data: no tool takes an instruction from it.
- Only full designers get the tab (`pg_design_ai_editor_config()`): a content-level user never sees it.
- Over the API a request has the same tools without the Console's lines; with no Studio open its proposal reads "Not tried in a browser" with "Check it now".
- A request's work file and transcript: `data/design_ai/`; words and answer are talk lines.
- Labels through `_sdT()`; the look: "ASSISTANT TAB" of `style_designer.css`, `--sd-*` only.

## Which file holds each part?
- The tab, scope, start rows, refusals: `designer-assistant-tab.md`; the column: `designer-right-column.md`; the drawn look: `studio-assistant-drawing.md`.
- The work's list, Stop, "Go on", "Start again": `designer-assistant-work-list.md`; a fault of the site: `studio-assistant-site-fault.md`.
- Context row and ring: `designer-assistant-context.md`; the talk and "New conversation": `assistant-page-conversation.md`; "Show earlier": `assistant-tab-show-earlier.md`.
- The "+" menu: `studio-assistant-attachments.md`; the picker's permission: `-permission.md`.
- Operations: `designer-assistant-apply-answers.md`, `studio-assistant-details.md` (page_details, design_details), `-replace-place.md` (replace_text_many, place_component), `assistant-bind-list.md` (bind_list), `assistant-move-to-variables.md` (move_to_variables); site parts added: `assistant-site-add.md`, `assistant-add-capability.md`; an unreadable answer: `designer-assistant-unreadable-answer.md`.
- Checks: `studio-assistant-check.md` (server), `studio-assistant-browser-check.md`, `-browser-result.md`; "Fix what is found": `assistant-fix-found.md`.
- The Console: `designer-console-assistant.md`; pictures: `assistant-draw-picture.md`, `assistant-page-photo.md`; recipes: `assistant-recipes.md`; a site from a description: `site-run-from-assistant.md`.
- Whole design: `designer-assistant-site-request.md`, `-site-set.md`, `-site-component.md`, over the API `-site-api.md`.
- A proposal's "Compare" before Apply: `designer-proposal-compare.md`.

## What was left out?
- A browser on the server; a monthly allowance on the gateway; reading a chosen folder's files first.

## How is a part added?
- A tool in `includes/fn/designer_ai_<part>.php`, its line in `designer_ai_work.php`, a start row in `STARTS` (`designer_ai.js`), its memory file here.

Related: designer-assistant-tab.md, studio-assistant-drawing.md
