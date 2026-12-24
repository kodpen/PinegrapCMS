---
name: workspace-dates-site-format
description: Workspace dates a person reads follow the site's date order and clock; which d.m patterns stay (model prompts, export, note versions, calendar cells) and the test that stops a new one
---

## How does a Workspace screen write a date in digits?
- With `pg_short_time_text()`, `ws_time_label()` or `ws_day_label()` (`ui/short-dates-site-order.md`), never `date('d.m…')`.
- Moved: approvals, share links (item, board, channel lines), guests (link's end, messages' time), Mailboxes and quoted mail, meeting notes, discussions' "kept until", agents' reports, wakes, "Last seen" and last knock.
- Moved too: a change card's page time and revision, a customer card's days, a repeat's "until", a task reminder's mail and "went on", the discussion closed when nobody is left, Claude's and voice's "wait until", flow send hours, holidays, the Data tables list's deleted rows.
- Symptom: a month-first, 12-hour site read "24.12.2026 16:05" on an approval card beside a message time "12/24 4:05 PM".
- A line written into a message, a note or a mail (a share, a meeting note's title, "On …, … wrote:") keeps the format the site had that day.
- `assist_record.php` shows seconds: `g:i:s A` or `H:i:s` by `pg_time_format_code()`.

## And in the browser?
- `hashMessageWhen()` (`assets/js/workspace.js`) says a recent message pick's time as `ws_time_label()` does. It reads the order and the clock from `datetimepicker_options`, which `get_date_picker_format()` prints on every Workspace page and in the record loader; `CFG` holds neither. Without it: day first, 24 hours.
- `when()` (`assets/js/workspace_flow.js`) does the same for a flow run's moments: the runs list, the run's panel, a box's Started and Ended, a counts pill's runs, the job record, a variable's last change. It took the order from the panel's language before, so a month-first site read "Started at 22.12.2026 12:45".
- Not moved: the copied messages (`copySelected()` in `workspace.js`), `workspace_board_channel.js`, `workspace_page_card.js`, `workspace_conversation_timeline.js` still use `toLocaleString()`.

## May a line that is stored say Today or Tomorrow?
- No: it is read on later days. `ws_task_due_label()` and `ws_scheduled_moment()` are for text drawn when it is read; a kept line takes `pg_short_time_text()` (`ws_calsync_due_text()` in the Site Log line of a task moved from a calendar, `ws_flow_hours_moment()`). Bell lines keep only their title, which holds no due date; the rest is drawn from the row.

## Which patterns stay fixed, and why?
- Told to a model, which does not know the site's order: the recap's lines (`briefing.php`), the status draft (`ws_status_ai_tasks()`; the form's own `due` follows the site, `due_date` beside it is `Y-m-d`), the waiting approvals (`runs_ai.php`, from `closes_at`).
- `saved_full` of a note's version (`notes.php`): `ws_api_note_version_time()` (`api_threads.php`) parses it as `d.m.Y H:i`. Moving it needs a timestamp beside it first, or the API's `saved_at` turns null.
- The channel export (`channel_export.php`, `workspace_channel_export.php`): the same Markdown is an API answer.
- `H:i` of calendar cells (`calendar.php`, `my_calendar.php`, `personal_ical.php`): sorted and turned into minutes.
- `flow_values.php`: the shapes a flow can write a date in.
- `ws_written_day_pattern()`: the day before the month in words, by language.

## What is still to be moved?
- `actions.php`, `ai.php`, `flows.php`, `refs.php`: the "Still to be moved" list in `tests/workspace_dates_site_format_test.php`. That test fails on a new `'d.m…'` line in `includes/workspace/`; when a file is moved, lower or drop its number there.
- Moved in #19080: the `date` fields of a change card (`ws_change_show()`), the review date of an assistant's card (`ws_assist_rd_date_text()`), a Data table's deleted rows ("deleted for good on"). They were put together without `date()`, or outside `includes/workspace/`.
