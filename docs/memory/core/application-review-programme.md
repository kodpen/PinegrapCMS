---
name: application-review-programme
description: Application programme settings (AR2): the Forms screens, the period check in the submit path, the entry row with eligibility, the override, criteria templates
module: application_programs
---

## Where are a programme's settings?
- Forms › Application programmes (`view_application_programs.php`, printed list) and a programme's screen (`edit_application_program.php`), both behind `validate_forms_access()`; a role 3 user sees only programmes on forms in folders they may edit (`pg_application_program_forms()`, `check_edit_access()`).
- Code: `includes/fn/application_programs.php`; pure parts tested in `tests/application_programs_test.php`.

## What does the programme row keep?
- `rounds` JSON: list of `{criteria: [{id, name, weight}], reviewers, ends_at, spread, rank_by, cut, cid_top}` (ranking: `application-review-ranking.md`; ids: `application-review-criterion-ids.md`). `reviewers_per_entry` mirrors round 1.
- `eligibility` JSON: rules of `pg_application_eligibility()` keyed by the form field's name. Typed as "18-30" (either end may be left out) or "A, B" (`pg_application_rule_from_input()`).
- `waitlist_auto`: a switch (`application-review-decisions.md`).
- A Save from a page older than a colleague's is refused once (`pg_application_setup_stamp()`), typed values kept.
- `blind_fields` JSON: field names; `texts` JSON: `outside`, and `accepted`/`rejected`/`waitlisted` each `{subject, body}`; `category_field_id`: a pick list, radio button or check box field.
- Criteria templates: `config_text` row `application_criteria_templates`, list of `{name, criteria}`; "Save as a template" names it after the programme and round, same name replaced, 50 kept.

## When does the form refuse an entry?
- Status 0 (draft): never, the form works as before. Status 1: before `opens_at` and from `closes_at` on. Status 2 (closed): always (`pg_application_period_state()`).
- `custom_form.php` refuses a new entry or a new draft with the programme's `texts.outside`.
- A draft saved for later is completed in `edit_submitted_form.php`; the submitter may finish it from the opening time until the close, a forms manager always. The form's page shows the text in place of the form (`application-closed-form-and-incomplete-record.md`).

- The status pill says "Planned" before the opening time and "Closed" past the closing time (`pg_application_program_status_pill()`); the stored status stays 1.

## What happens after the save?
- A completed submission gets its `application_entries` row in the open programme, whichever path completes it (`application-entry-paths.md`). Eligibility never refuses: a failing entry is saved and marked not eligible.

## How is a not eligible entry let in?
- The submitted form's screen shows an "Application" card to forms managers: pill Eligible, Not eligible (amber), Let in, with the reasons in words (`pg_application_reason_text()`).
- A not eligible entry can be sent a correction link from the same card.
- "Let it in" needs a note: `eligible` 3, the note beside the reasons as `override {note, by, at}`, an `audit_log` line on `application_entry`, written only when the row changed (a second press writes none).

## How does a programme open and close?
- "Open for entries" refuses while `pg_application_program_missing()` lists `period` (no closing time) or `criteria` (no round, or weights not 100), or another programme of the same form is open. A passed closing time is refused, and an open programme's save without both (`application-programs-hunt.md`).
- "Add programme" opens a drawer on the list (name and form; a refused add reopens it with `?add=1`); the programme starts as a draft.
- A press of "Open for entries" or "Close" on a page drawn before the status changed ends with an error. Before 2026-11-26 it fell through to the Set-up save, wiping the rounds.
- "Close" sets status 2. Delete is in the list row's "more" menu, last and danger with a confirm, only for a draft with no entries. Each create, save, status change and delete is an `audit_log` line on `application_program`.

Related: docs/memory/core/application-review-rules.md, docs/memory/core/application-review-store.md, docs/memory/core/application-review.md
