---
name: assistant-tab-hunt
description: Bug hunt of the Studio's Assistant tab (2026-12-12): reader's place, every waiting request carried on, the saved assistant, page switch, Apply all; what read clean and was left
---

## How does the list keep the reader's place?
- `drawList()` goes to the list's end only when the reader was within 24 px of it, or for a new request, a refusal or a fresh list (`state.toEnd`); otherwise the reader stays on the card they read (`PgDesignerAIList.scrollAfter()`).
- Symptom before: every status call while a request ran redrew the list at its end, so a person reading an older card was pulled down every 12 s (Claude) or 1.5 s (Pinegrap AI).

## Which waiting request does a status call go to?
- The one due first (`PgDesignerAIList.pollNext()`): each at its own pace from its last call (`state.polled`), Pinegrap AI every 1.5 s, Claude every 12 s; just asked, in 400 ms the one not looked in on yet. Still one call at a time.
- Symptom before: the call always went to the oldest waiting request. An older Claude request (minutes) held up a newer Pinegrap AI one, which moves only by these calls, until the hourly job.

## Which assistant does the writing box start on?
- `PgDesignerAIList.agent()`: the one chosen now if ready, else the one this browser saved (`pg_sd_ai_agent`), else the first ready. Both first reads use it: `load()` and `boot()` (the read 1.5 s after the Studio opens).
- Symptom before: `boot()` took the first ready assistant, and the tab opened after it kept that one: a person who asks Pinegrap AI found Claude in the box.

## What does a status answer for a card not listed do?
- Nothing: `PgDesignerAIList.replace()` only replaces a listed card. A call under way when the Studio went to another page answered for the page left; its card joined the new page's list, the Context row read it and the tab carried it on.

## What does Apply all do for the page on the canvas?
- Every pending proposal of the set for that page goes on the canvas, oldest first, each by Apply in turn (`PgDesignerAIList.here()`); before, only the last one did (#15289). A card's button row wraps in a narrow column (`.sd-ai-prop-btns`, #15297).

## What read clean?
- The start (rows, More under 300 px, the recipes link and its six rows, "Build the site from a description" and its question), the unsaved page's note, Show earlier (the reader's place, the row going), New conversation with its mark and Previous conversation, the folded rows of lines asked elsewhere, the Context row and the ring, Stop and the stopped card's Go on / Start again, at 1,440 and 390 px, light and dark.

## What was left?
- Not read: `designer_ai_check.js` (the browser check), a set's cards (Apply all), the picture card's drawing in the browser.
- Seen, not changed: the "Build the site" box stands 6 px wider than the list's cards (`.sd-ai-site` margin 4 px against the list's 10 px padding); dates before today follow the browser's locale (`toLocaleDateString()`), not the panel's language.

Related: docs/memory/designer/designer-assistant-overview.md, docs/memory/designer/assistant-tab-show-earlier.md, docs/memory/designer/designer-assistant-work-list.md
