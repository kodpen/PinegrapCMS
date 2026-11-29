---
name: submitted-forms-answered-filter
description: All Submitted Forms' pill "Answered", the quiet toggle "Not answered", the chip "Last 24 hours" the dashboard's Reply row opens, and the pressed look of a quiet toggle
module: form_reply
---

## What does All Submitted Forms show?
- The pill "Answered" (`pg-tone-blue`) after the state pill in the Status cell, from `answered` in the list's read (`pg_form_answered_sql()`, `data/form-reply-helpers.md`).
- The quiet toggle "Not answered" (session key `answered`, `no` or `any`): `pg_submitted_form_list_unanswered_sql()`, `complete` 1 (a form saved to finish later waits for nobody) and not answered.
- Session key `recent` `1`: submitted within 86400 s of now (`pg_submitted_form_list_recent_sql()`), since the date range is whole days. Set only by the dashboard link; shown while on as the active chip "Last 24 hours", which takes it off (`recent=0`).

## How does the dashboard open it?
- The Next up card's Reply row counts with `pg_submitted_form_list_waiting($user, $now)` what `view_submitted_forms.php?answered=no&recent=1` shows, with the list's folder rule (`ui/dashboard-v2-queue-card.md`).

## What does a pressed quiet toggle look like?
- `pg-button-quiet[aria-pressed="true"]` (`backend.src.css`) takes an accent tint and ring; before it Unread looked the same on and off.
