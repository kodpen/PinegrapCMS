---
name: privacy-request-answer
description: "Prepare the answer", the Answer tab of a privacy request's drawer (KV4b, #10894): four numbered steps, the gather (export counts or erase dry run), the kind's text, Send / Erase and send
module: privacy_requests
---

## How is the Answer tab built?
- `pg_privacy_request_answer_pane()` in `includes/fn/privacy_requests.php`: Bootstrap 6's `ol.stepper.pg-stepper-cards` (`ui/step-rail.md`) drawn by `pg_privacy_request_answer_stepper()`. KV4b adds no Design examples section; DX2 (#10885) draws numbered steps there (architect, channel message 11228).
- Four steps: "Check who asks", "Gather", "Write the answer", "Send". Each folds in a `<details name="privacy_answer_step">`, so one is open at a time; its summary ends in the look's fold chevron (`.pg-sub-fold-chevron`, turned while open by `.pg-stepper-cards details[open]` in `backend.src.css`). A done step is `.active.theme-success`, the current one `.active` with `aria-current="step"`, a later one plain; `.theme-reset` keeps the theme out of its buttons.
- States from `pg_privacy_request_answer_steps()`: before the check only step 1 is open; after it "Write the answer" is open and current, Gather done and folded, its line what it found (`pg_privacy_request_gather_line()`: "No record of this person", else "N records in M sections"). A gather that stops (`refused`, `self`, `request`) stays open and Send stays disabled.
- PC2 (2026-12-02): before, Gather stayed open after the check, Write folded and Send enabled, so the e-mail could go with its text never on screen.

## What does each step do?
- Check who asks: the "I checked who asks" box (`verified_at`) and a quiet Save; the screen comes back on the Answer tab (`tab` field). A note under the box only where the step's line does not say it (form, marketplace); a staff request has none.
- Gather runs only once checked, when the drawer is drawn (`pg_privacy_request_gather()`): an erasure runs the erase dry run (`pg_privacy_erase(..., false)`), listing what is erased and what the law keeps with personal fields replaced; every other kind the export's counts by section, and a link to Personal data export. Nothing is written and no audit line.
- Write the answer: a textarea filled from `pg_privacy_request_answer_text()` (greeting, the kind's paragraphs with the gathered lists, "Kind regards," and the site's name); staff changes it. The e-mail carries no file: the information answer lists the records and, under the text, a signed download link valid 7 days (`privacy-request-export-link.md`).
- Send: who it goes to and what follows. The button is the drawer's foot.

## How does the foot change?
- On Answer: Cancel and "Send the answer" (fill), or for an erasure "Erase and send" (danger, a confirm that it cannot be undone), disabled until the steps allow it; not printed while another open request holds the erasure (`privacy-request-holds-erasure.md`). On Request and History: Refuse, Cancel, Save. The script swaps them by `data-privacy-foot`.
- `action=send` calls `pg_privacy_request_send()`; its codes become errors inside the drawer, which keeps the text written. An erasure is done first, the e-mail goes once it is whole: `privacy-erasure-can-be-finished.md`.
- The server holds the disabled Send too: a correction, objection or other answer runs the gather and returns `refused` when the steps do not allow sending (`pg_privacy_request_send_gathers()`); an erasure and an information answer are refused by their dry run and export. Refuse is not held (#11779).

## What was fixed on the way?
- History reads `audit_log.user_id, username` (`pg_privacy_request_history_query()`, pinned), never `actor_name`, which does not exist. The drawer named by the address opens through `pgUI.ready()`; on a phone the sheet is 88vh (`--pg-drawer-height`).

## Tests?
- `tests/privacy_request_answer_test.php`: the step states, Gather's line, the gather mode and lists, each kind's text, the stepper markup, the request let through.

Related: [[privacy-requests]], [[personal-data-erasure]], [[personal-data-export]]
