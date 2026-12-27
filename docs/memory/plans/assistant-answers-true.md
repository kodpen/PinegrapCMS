---
name: assistant-answers-true
description: Plan (owner 2026-12-26, a walk with Pinegrap AI on the trial site): what an assistant says and what its card writes agree and are right; steps AT1-AT9, the first four before the release
priority: 8
---

## What is asked?
- Owner (2026-12-26): talk with Pinegrap AI on the trial site for a while, list what it lacks and write the plans. Ten turns were walked in "Ask the assistant": a product made, changed and binned, a report, an order's papers, a blog draft, the web, a new conversation, a page design. What was seen: `workspace/assistant-walk-2026-12-26.md`.
- What it did well stays: it asks before it writes, a new product starts off sale, a draft is written at once with its link, a second apply of the same record is refused, "New conversation" starts clean.

## Which steps hold the release?
- AT1 An amount is told right. One order was told as 6,490.00 in one answer and 64.90 in the next: a total in minor units reached the model. Every reading tool gives money through one function, as the formatted amount with its currency; a test walks every tool's answer for a bare minor-unit number. The report tool's sales figures are tried against the Sales report.
- AT2 The words and the card agree. Asked for a product's "short description", the answer said so and the card wrote the product's name. A proposal names every field by its screen's label, in the answer and on the card from one list; a field the record does not have is asked, never mapped to another.
- AT3 A page's own CSS is never replaced unread. A design proposal replaced it and said afterwards it had not read what was there. The tool adds a rule; a whole replacement is refused unless the same request read the CSS, and the card then shows what goes.
- AT4 One job, one card. One new product came as a single-record card and a bulk card of one row; the second stayed open after the first was applied. The bulk tool refuses one row where the single tool exists, and a card whose twin was applied closes with that line.

## Which steps follow?
- AT5 Nothing inner reaches the person: a card's inner id ("c33"), the line that counts the proposals under an answer, a half sentence taken back, a record's number where its name stands. One filter on the answer's text and a line in the instructions. Times are told in the site's time, never UTC.
- AT6 A card names a record as its screen does. A collection's post was shown as "Form: <reference code>" with "Completed: No" and raw field names; a product's options by their stored codes. One naming function for every record kind: the title its list shows, the place it lives in, the screen's labels and option texts.
- AT7 A card says the truth about undoing. "This cannot be undone" stood on a new record and on a field change; it is written only where nothing brings the record back, and "Apply all" names the deletions for good among its cards. The bin has one name everywhere.
- AT8 Every string of a card is translated ("Makes these 1 new records at once." stood in a Turkish talk); singular and plural are two sentences.
- AT9 A screen an answer names comes with its button, as the Sales report's does; a talk keeps its place while a confirm box is open.

## What is not in this plan?
- Question cards: `assistant-asks-alike`. The web, drafts and looking at what it made: `assistant-looks-back`. An order's invoice, delivery note and files into the talk: `assistant-chains`. Past conversations in a list: `assistant-conversations`. An open screen that shows what the assistant changed: `workflow/decisions-made-product-403.md`. What a person typed and has not saved: `assistant-actions`.

## How is a step done?
- One PR a step, with a test that failed first; AT1 to AT4 are tried on a sandbox with a real assistant turn, and the PR says what was not tried. No schema. A step that changes a card keeps the builder of `assistant-asks-alike`.
