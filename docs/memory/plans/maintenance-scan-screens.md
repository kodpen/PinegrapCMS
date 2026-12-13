---
name: maintenance-scan-screens
description: Plan maintenance-scan, the screen in words, part 1: the pane, its head, the Problems row with its bar, its list rows, the tick boxes and each row's states; the markup each part is copied from
priority: 6
---

## What is the model?
- The owner refused a hand-drawn sketch (2026-12-13): "gerçek arayüz öğelerinden modernize şekilde tasarım çıkart. design_examples incele". The screen is built only from parts that exist: the Design examples pattern "Settings pane" and the markup of the Security Scan and Tools cards as they are today. The pictures sent to him: agent channel messages 2155 and 2156.
- No part of a look of its own. A part that seems missing is asked of the architect (`workflow/screen-described-in-plan.md`).

## How is the pane put together?
- `.pg-sm-heading`: the title "Maintenance scan" (`.pg-title-section`) and the purpose line (`.pg-sm-desc`): "Checks the site's health, files and security in one scan and lists only what it found wrong."
- The head, one line: left a `.pg-result` (icon tile, `.pg-result-title`, `.pg-result-line`), right the quiet small button "Scan now" (`pg-button pg-button-quiet pg-button-sm`, `bi-arrow-repeat`).
- Then one `.pg-set-fold` with the rows in this order: Problems, Tools, "Quarantine and ignored", Schedule. One row open at a time; Problems opens by itself while a line is high or critical.
- The dialog's Save is the pane's one filled button and saves the Schedule only. Every other button is `type="button"` with `no-submit`.

## What does the head say?
- Problems found: amber tile, "4 problems found", line "Last scan today 03:00 · 26 checks, 6,515 files, 209 records · 22 checks clean".
- Nothing wrong: teal tile with a check, "No problem found", the same line.
- Never scanned: grey tile, "Not scanned yet", line "Run the first scan to see the site's state."
- Running: the line reads the phase ("Scanning now: files, 2,140 so far") and the button is off with "Scanning".

## What does the Problems row say closed?
- Icon tile `bi-clipboard2-pulse` in the tone of the worst line; name "Problems"; line "4 problems · 2 high"; the pill of the worst severity.
- Nothing wrong: grey tile, line "Nothing to do", teal pill "Clean".

## What is in the bar above the list?
- Left a `.pg-seg` filter with counts (`.pg-seg-count`): All, High, Medium, Warning; a severity with no line is left out.
- Right "1 selected" (`.pg-text-meta`), the links "Select all" and "Select none", then the small button "Fix the selected"; with one line ticked it reads "Fix the selected one". Off at 0.

## What is one row of the list?
- A flex line: the tick box (`.form-check-input`) in a slot of its own, then the card's own `.pg-list-row`: icon tile in the severity's tone, `.pg-list-row-head` with the title and the severity pill, a `.pg-list-row-text` with the place (a file in `font-monospace`) and "found 2 days ago", a second `.pg-list-row-text` with what the tick does, then `.pg-list-row-actions` when the row has a button.
- Tones as the scan's today (`pg_security_severity_face()`): critical rose, high amber, medium blue, warning grey.
- What the tick does, in the person's words: "If ticked it is moved to quarantine; Restore puts it back." "If ticked the missing rules are written again; a copy of the file is kept." "If ticked they are ignored with your note."
- A line with no fix has a dash in the box's slot, the sentence "Not fixed with one click: you decide whether to trust the proxy." and one quiet small button to where it is settled ("Open trusted proxies").
- A grouped line names the first four and "and 3 more", and has the ghost button "Show the 7 keys", which opens the single findings under it with their own actions.
- A line the person may not fix has no box and says who can ("An administrator can fix this.").

## At 390 px?
- The bar wraps: the filter on its own line, then the count and the button. A row keeps the box left; the pill drops under the title; the actions wrap.
