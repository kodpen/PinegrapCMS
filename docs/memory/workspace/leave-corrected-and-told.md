---
name: leave-corrected-and-told
description: Who changes or removes a leave on the Workspace plan, which of the two people concerned hears of it in the inbox, and days in a row read as a range in the warnings
---

## Who may change or remove a leave? (#19142)
- `ws_can_edit_event()` (schedule.php) is the one place; the panel, the Site API, Pinegrap AI's plan changes and `ws_event_delete()` ask it. The rule is pure in `ws_event_edit_right()`: `full`, `leave` or none.
- `full`: the item's maker, a holder of the Workspace settings right, and for a whole department's item its lead.
- `leave`: a leave (kind `leave`, scope people) also belongs to the person it names alone, and to the lead of everybody it names. The lead of an archived department has neither (`ws_lead_departments()`).
- Every other item about people keeps the maker and the settings holder.
- Architect (2026-12-24): somebody back early must be able to say so. Before, "You cannot change this item." met both, and a second `/away` left the first leave standing: still away, tasks refused, quiet hours on.

## What may the `leave` right not do?
- Change the kind, the scope or the people (`ws_leave_kept()` in `ws_event_save_check()`, so the dry run too): the refusal says that only the days, the title and the note can change. A maker still may.
- The plan item form shows them closed (PR #19781): `ws_event_get` sends that sentence as `kept_reason` (`ws_leave_kept_reason()`, the save's own), and `eventForm()` disables Kind, Who and the people, lists only the people the leave names, and writes the reason under Kind. Before, they were open and the save refused.

## And somebody with no right over the item?
- The form opens closed (PR #19925): `ws_event_get` sends `closed_reason` (`ws_event_closed_reason()`, the save's and the delete's own sentence), `eventForm()` disables every field, writes it on the first line and hides the footer; Join and Meeting note stay. Before, the fields were open with no Save.

## Who hears of it?
- `leave_told.php`, inbox kinds `leave_entered`, `leave_changed`, `leave_removed`. Somebody else entered, changed or removed it: each person it names. The person did: whoever entered it (its maker).
- `ws_leave_news()` (pure) decides; nobody hears of what they did themselves, and a save that changes no day, title or note tells nobody. A leave of a whole department or the company tells nobody.
- An unread line about the same leave is replaced, so one stands; `GET /workspace/inbox` names the three kinds and `timer_kept`; days moved by the same person before "entered" was read stay "entered".
- "(was …)" names the days the reader last knew, also after several changes unread (`ws_leave_days_known()`). The unread line of whoever changes or removes the leave goes, whether somebody else is told or not.
- The days are kept beside the line in `ws_scheduled_notices` as JSON, not as a sentence: a removed leave has no row left, and the reader's language is not the writer's. The device is woken after they are written (`batch`).

## What if the person is away on those days already? (#24046)
- A leave that adds no day is not written: `ws_event_save_check()` refuses it when every day of everybody it names is covered by a leave, and names the person and the days.

## How do the assignment warnings say days? (#19144)
- `ws_assignment_check()`: days in a row are one range, "is away on Wed 12/23 – Tue 01/12"; the same in "Not a working day" and "over their day", where a range names its lowest and highest load ("110–140%"). `ws_days_told()`, `ws_day_loads_told()`; the day's order stays `ws_day_label()`'s.
- Before, a three-week leave listed 21 days.

Tests: `tests/workspace_leave_corrected_test.php`. Related: `mail-away.md` ("I am away", a different thing: a person's own plan and e-mail answer).
