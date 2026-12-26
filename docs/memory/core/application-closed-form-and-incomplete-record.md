---
name: application-closed-form-and-incomplete-record
description: Outside its application programme's period a form's page shows the "Text outside the period" in place of the form; a record turned back to Incomplete is no entry until it is completed again
module: application_programs
---

## What does a form's page show outside its programme's period?
- The programme's "Text outside the period" in place of the form, on a designed and a classic form page alike (#19749): the refusal the person got only after filling the form in and sending it (#19320). An empty text gives "This form does not take applications at the moment." in the site's language. Staff see the text on the site too, as their sending is refused too.
- `pg_application_form_outside_text()` asks `pg_application_submit_refusal()`, so the page and the submit path cannot disagree. It comes after the switched-off form's answer and before the answered-once rule.
- In the designer and its Preview the form stays (`pg_cf_form_outside_text()`).

## Which clock and words does a visitor abroad get?
- The times are in the site's time zone; the text is the programme's own, printed as typed. Nothing is worked out for the visitor's zone, so the text should name the zone.

## What of a stored page when the period turns?
- Opening and closing by the clock saves nothing, so no cache generation is raised. The page names the next turn with `pg_page_cache_ends_by()` and its stored copy ends there. Without it a text page stored before the opening went on refusing for up to the cache's lifetime.

## What if the programme closes while the form is being filled in?
- Sending is refused with the same text and nothing is stored; the browser's Back still holds the answers.

## When can a draft of a programme's form be completed?
- Owner (2026-11-20): with a programme the submit path gains the period check, and completing a draft is that path. Before the opening time the submitter's completion is refused with the same text and the draft is kept; a forms manager completes it always. A programme that closed while the draft was open refuses it as before.

## Is a record turned back to "Incomplete" still an entry?
- No: one with no decision leaves the counts, the reviewers' queues, reminders, the ranking, the next round, Decisions, the report and the Site API until it is completed again (#19321). Its entry row and scores are kept, and completing it checks its eligibility again.
- An entry with a recorded decision is left as it is.
- The rule is `pg_application_entry_counts()`; a list reads its SQL twin `pg_application_entry_counts_sql()`, and a new list of `application_entries` must too. Deleting a programme, the privacy export and retention read every row on purpose.
- Its "Application" card says so and offers neither "Let it in" nor the correction link.

Tests: `tests/application_incomplete_record_test.php`, `tests/application_form_outside_period_test.php`.

Related: docs/memory/core/application-review-programme.md, docs/memory/core/application-entry-paths.md, docs/memory/platform/page-file-cache.md
