---
name: wide-changes-new-year-walk
description: Regression walk of 2027-01-01 over what landed since #23516: old and new code beside each other on one database, every screen, action and API route compared; what broke, how it is repeated
---

## What did the wide changes of the new year break on other screens?
- One thing: `payment.transaction_id` of `GET /orders` was `""` instead of `null` for an order without one (a counter sale). `pg_payment_unanswered_shown()` answers a text; the presenter keeps null now (`tests/api_order_present_test.php`).
- No function was called where its file is not loaded, and no screen other than the changed ones looks or reads differently.

## What else was met and fixed?
- Site Settings, Assistants and agents, at 390 px: "Finish the set-up" stood where the short "Edit" stands and left the assistant's name four letters in German, Spanish and French. It has a line of its own on a phone (`.ws-agset-finish`).
- Studio: the Navbar, Footer and Modal entries had icon names Bootstrap Icons lacks, and the icon chooser offered two such. `tests/design_template_icon_names_test.php` reads every `style_designer*.js` now. In published versions too.
- `POST /workspace/tables/{id}/card` refused with the bare code ("Refused: card_exists."): `ws_api_wtable_message()` says the panel's sentence.

## What was compared, old code beside new?
- Panel: 781 addresses at 1,440 and 390 px as administrator, 335 as a person with few rights (half at each width), a third of the 781 in German, Spanish, French and English: visible texts, each class's computed style, cut words. Site: 152 pages as a visitor at both widths, 35 as a customer.
- 149 panel actions as two people and 342 Workspace actions, each empty and filled; 361 root files without a screen by GET and POST; the API's GET routes and its writes as rehearsals with the same bodies.
- On the new code alone: 901 panel pages (dark at 390 px too), 235 exports and downloads, 28 edit screens saved with the rows before and after, 8 settings panes saved, 92 dialogs, the links to a section of a screen (69) or a settings card (74), 360 MCP read tools, the 29 jobs.
- By hand: orders placed at 1,440 and 390 px, paid, shipped, invoiced, cancelled, refunded, restored; their mails and a campaign in a mail sink; a page built in the Studio, published, changed with Ctrl+S; a Workspace message read by a second person.

## What looked like a fault and was not?
- "jQuery is not defined" on each page of the starter site: the trial's browser kept the CDN out.
- "Loading…" on the Workspace's screens in the new code alone: the tracing of `function_exists()` slows a request; without it the new code is as fast as the old.
- Status lines of the dashboard in another language: they are kept for a while, and the language was changed in the database, not in Site Settings.

## What was not tried?
- A real card payment, carrier, marketplace, SMS, push or model: none is called from a sandbox. Webhook receivers only with refused or empty bodies; the update only as its screen and the installer's run.
- PHP 7.1 and MySQL 8 (CI and the merge trains run the tests on 7.1), Safari and a real phone.
- Workspace writes that delete, leave or close; drag and drop.

## How is it repeated?
- `git worktree` of the older commit on port 8001 with the sandbox's `config.php`, `data/files` linked (`ui/panel-screenshots.md`), in the sandbox's network; walk one list of addresses in two browser contexts at once and compare texts with the figures taken out.
- Calling every action empties the sandbox's shop (products and groups switched off): do it last, or dump the database first.

Related: docs/memory/release/wide-saves-29-december-walk.md, docs/memory/core/functions-manifest-load.md, docs/memory/core/lighter-load-hunt.md
