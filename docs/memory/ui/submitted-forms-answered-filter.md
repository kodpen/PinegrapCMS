---
name: submitted-forms-answered-filter
description: Submitted Forms' pill "Answered", the quiet toggle "Not answered" (never on a content form or a form that waits for no reply), the chip "Last 24 hours", the content form rule, a pressed quiet toggle
module: form_reply
---

## What does All Submitted Forms show?
- The pill "Answered" (`pg-tone-blue`) after the state pill in the Status cell, from `answered` in the list's read (`pg_form_answered_sql()`, `data/form-reply-helpers.md`).
- The quiet toggle "Not answered" (session key `answered`, `no` or `any`): `pg_submitted_form_list_unanswered_sql()`, `complete` 1 (a form saved to finish later waits for nobody), not answered, not on a content form (`pg_form_content_sql()`), and on a form that waits for a reply (`pg_form_awaits_reply_sql()`, `designer/custom-form-awaits-reply.md`).

## What is a content form?
- The blog form (`pg_blog_form_page_id()`) or a form with the collection flag (`custom_form_pages.collection`, read only when `pg_coll_ready()`): `pg_form_is_content()` and its SQL twin `pg_form_content_sql()` in `includes/fn/form_reply.php`. Owner (2026-12-04): a content form waits for no reply (`workflow/decisions-made-product-158.md`), built by RP1.
- Its records are in no count of submissions waiting: the Next up card's Reply row, the Form submissions card's foot, the Not answered filter, all through the one condition. Its submissions still count everywhere else; the menu's unread count stays.
- A form that does not wait (switched off, or not chosen and without a text area) is left out the same way; FN5, #13783 (owner 2026-12-04, `workflow/decisions-made-product-160.md`). Before it a newsletter sign-up or a survey counted as unanswered.
- Narrowed to forms none of which waits (the Custom Form pick, or every checked form with the advanced filters, `pg_submitted_form_list_none_waits()` over `pg_form_awaits_reply_facts()`), the list does not offer "Not answered" or its "Last 24 hours" chip, and a kept `answered=no` or `recent=1` is not applied (`pg_submitted_form_list_reply_conditions()`), or it would hide rows with no button to take it off. Before #13473 `recent` stayed applied with its chip hidden.
- With the Page filter set inside a form name (`form_page`), the picked page decides, not the name's pages (`pg_submitted_form_list_reply_forms()`); before #15050 a page that waits for no reply kept the toggle, which emptied its list.
- Session key `recent` `1`: submitted within 86400 s of now (`pg_submitted_form_list_recent_sql()`), since the date range is whole days. Set only by the dashboard link; shown while on as the active chip "Last 24 hours", which takes it off (`recent=0`). `older` is its other side, the chip "Older than 24 hours", set by the dashboard's line for older submissions (`dashboard-older-waiting.md`).

## How does the dashboard open it?
- The Next up card's Reply row counts with `pg_submitted_form_list_waiting($user, $now)` what `view_submitted_forms.php?answered=no&recent=1` shows, with the list's folder rule (`ui/dashboard-v2-queue-card.md`).

## What does a pressed quiet toggle look like?
- `pg-button-quiet[aria-pressed="true"]` (`backend.src.css`) takes an accent tint and ring; before it Unread looked the same on and off.
