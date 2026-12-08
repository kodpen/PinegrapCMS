---
name: bug-hunt-areas-personal-plan-mail
description: The bug hunt of Workspace Add to my calendar on a mail (2026-12-08): three faults fixed in the drawer's fill and the card's state, what read clean, what was left
---

## What was read?
- `includes/workspace/personal_plan_mail.php` whole; the New plan drawer and `fromMail()` in `assets/js/workspace_my_calendar.js`; the card and menu wiring in `workspace.js` and `workspace_mail.js`; the save and the mail plans in `personal_plans.php` (read only); `tests/workspace_personal_plan_mail_test.php`.

## What was fixed?
- A mail forwarded from Turkish Outlook ("İLT: Toplantı") filled the plan's title with "İLT:" left in: the mark list had `ilt`, and a case-insensitive "i" never matches the dotted capital "İ". `ws_personal_plan_mail_title()` now takes `[iİ]lt`.
- A changed invitation without a SUMMARY kept "Update my plan" on its card for good, even after the plan was updated: `ws_personal_plan_mail_state()` built the fill without the mail's subject, so its title was empty, the check refused it and nothing compared equal. With no title of its own only the times are compared.
- A one-day all-day invitation without DTEND (or with DURATION:P1D) on the spring clock change read as two days in the drawer and on the card: its end is 86400 s later, an hour past the next midnight. `ws_personal_plan_mail_fill()` takes the last day half a day before the end.

## What read clean?
- The offer (no guest, file, bounce, phone message), the gate of `ws_personal_plan_mail_item()`, one plan a person at the save, the mail line's channel check, the card's escaping, the UID LIKE for a changed invitation, the drawer's fill fields and `mail_item` sent only for a new plan, the remove confirmation's words.

## What was left, and why?
- A timed event ending at midnight (22:00–00:00) reads on the card as two days without hours: a look question, not a wrong plan.
- The same invitation mailed twice into one box reads as "Changed" with no Add button: the rule "a REQUEST whose UID an earlier mail of the box carried" is the architect's (2026-11-14), so not changed here.
