---
name: street-market-stalls-hunt
description: Bug hunt of a street market's office over one season (2026-12-28, #22983): applications, places, the public list by day, the weekly programme's calendar file; fixed, clean, left, what was not walked
module: calendar_event_remove
---

## Which story was walked?
- On a sandbox without the ERP, made-up data: a stall application at 390 px with a licence file, market days (check boxes) and stall size; an application programme with a waiting list; the public list of stalls filtered by day, also under `/en/`; a contact group of the Saturday stalls; a weekly event with a day taken off.

## What was fixed?
- A date taken off a repeating event, or put back, did not count as a save of the event. A visitor who took the event's calendar file again kept the cancelled date, as its SEQUENCE had not grown, and the API's `updated_since` missed the event (`commerce/calendar-event-ics.md`).

## What was tried and is clean?
- Five applications, one in the second language, one person applying twice: the records, their files, accounts, contacts, office and confirmation e-mails, the programme's entries.
- Accepting and refusing entries: the decision e-mails with their fields filled in.
- The list's filter by a URL parameter on a check box field: a stall with several days is found by each. In the second language the shown words are translated and the address keeps the stored word.
- A group filled by the rule "A form answer contains": it took those who ticked Saturday, and a person whose answer changed left it at the next recompute.
- Next season's form made with Duplicate Page: every question, choice and e-mail setting is in the copy, and no entry of this season (`designer/custom-form-page-copy.md`).

## What was only read, and is clean?
- The correction link, record revisions, renamed fields and choices in the programme's rules, reviewers' eligibility, the other writers of calendar events (Edit, API, Workspace).

## What was left?
- By decision or known: a list's search reads translated answers only with `translate_records` on (`designer/site-search-translated.md`); the calendar file keeps the event's stored language (`content-translation-calendar-events.md`); one invoice for many orders (#20545).
- Two different refusals at the same moment may choose the same next entry of the waiting list, and the second offers no place; read, not tried.
- Not in the product, wishes: closing a form by the number of applications, a discount for early payment, a time limit for the first on the waiting list, "does not contain" for a form answer (Saturday and no other day), one address to subscribe to a whole calendar, a copy of an application programme.

## What was not walked?
- The season fee for eighty, part payment, the refund for a storm day and the bank file; a draft saved for later; the hand-over to a relative; the warning after three no-shows; stars and comments; the season's report. Earlier hunts hold their parts: `housing-estate-year-hunt.md`, `erp/erp-bank-statements-hunt.md`, `designer/custom-form-finished-later.md`, `record-leaves-its-account-whole.md`.

Tests: `tests/calendar_event_exception_test.php`.
