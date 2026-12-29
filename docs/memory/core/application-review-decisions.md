---
name: application-review-decisions
description: A programme's Decisions tab (AR6, #11149): accepted, rejected, waitlisted, declined; the decision e-mails' preview and send; the waitlist call; the result on the submitter's form item view
module: application_decisions
---

## Where is it?
- The programme's screen, tab "Decisions" (`edit_application_program.php?id=…&view=decisions&filter=shortlist|round|all`), same gate as Set-up. Code: `includes/fn/application_decisions.php`.
- Filter "Shortlist": the current round's shortlisted and decided entries; "Round N" the round; "All rounds" all. `application-lists-paged.md`.

## How is a decision made?
- A row's select (No decision, Accepted, Rejected, Waitlisted; "Declined the place" only when accepted; a manager records it) and "Save the chosen decisions", or ticked rows with Accept, Reject, Waitlist.
- Both saves touch a row only while the decision its page showed (`shown[<id>]`) is still stored; the rest are counted in an error. Checked again at each row's write (`pg_application_decide()`): of two people saving at once the second wrote over the first (#23263).
- `pg_application_decision_allowed()`: any change to none or the three; declined (4) only from accepted (1); a declined entry never changes again, its select is disabled.
- A change writes `decision`, `decided_at`, `decided_by`, `mailed_at` 0 (declined keeps it) and an `audit_log` line `decision`.
- Each change and waitlist acceptance is announced as `application.decided` (`application-review-report.md`)

## How does the waitlist call work?
- Switch `waitlist_auto` (Set-up › Decision e-mails) on: Declined calls at once. Off: the row shows "Call the next".
- `pg_application_waitlist_next()`: the declined entry's category; among waitlisted entries the latest round, then the higher score by "Rank by", then the earlier entry. It becomes Accepted, its e-mail waiting.
- Once per declined entry: the call is the `audit_log` line `waitlist_call` (after `called`) on the declined entry, and `pg_application_waitlist_called()` reads it; the called entry gets a `decision` line with `called_for`.
- The call runs under the declined entry's `GET_LOCK` (`pg_application_waitlist_lock_name()`, 10 s; none got calls nobody): check, pick and accept inside it.
- Two places declined at once pick the same waiting entry: `pg_application_waitlist_take()` passes on to the next when another place took it (#23127).

## How do the decision e-mails go?
- Only on a press (`application-review.md`): the fill "Send the decision e-mails" opens a drawer: 1. counts per decision (e-mails, those with no address, "No text written"), 2. a preview per decision rendered with its first recipient's answers, 3. Send with the number that goes.
- The drawer names addresses getting both yes and no, and e-mails with an empty place: a form field the text prints outside `[[…||…]]` and the entry has no answer for (`pg_application_mail_gaps()`, #23279). Neither stops it.
- Texts: `texts.accepted|rejected|waitlisted` `{subject, body}`, plain text, `^^field^^` filled by `get_variable_submitted_form_data_for_content()`. An empty subject or text: nothing goes.
- Address: the rule of `get_submitter_email_address()`, read at once (`application-review-repeats.md`).
- The drawer posts what it drew (`mail_shown`): only those go.
- `pg_application_mail_send()` claims each entry by `UPDATE … SET mailed_at WHERE mailed_at = 0 AND decision = ?` before `email()` (queued), then writes `audit_log` `mail`. Refused: `mail-single-server-down-hunt.md`.

## What does the submitter see?
- `get_form_item_view.php` prints `pg_application_result_html()` above the entry (system layout) or before the layout's output (custom layout): the programme's name and Accepted, Not accepted, On the waitlist or Place declined.
- Only once mailed (`pg_application_result_visible()`, `mailed_at` > 0) and only to the submitter: this session's reference codes, the submitting account, or the account whose proven address matches (`pg_proven_email_address()`). No watcher.

Related: docs/memory/core/application-review-ranking.md, docs/memory/core/application-review-programme.md, docs/memory/core/application-review.md
