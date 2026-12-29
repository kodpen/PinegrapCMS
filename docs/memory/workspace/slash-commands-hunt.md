---
name: slash-commands-hunt
description: Bug hunt of the Workspace slash commands (commands.php, command_registry.php, api_commands.php): what was fixed, what read clean, what was left
---

## What was fixed?
- `/hatırlat 07:00 Ara` typed after 07:00 saved a reminder in the past that never came: a time alone is now tomorrow's once it has gone by, as /schedule reads it (`ws_command_remind_data()`, `workspace-command-remind-recap.md`).
- `/izin 22.12-26.12 Tatil` was refused ("Say the first day of your leave"), though /task reads that range: both now read it with `ws_parse_date_range_word()` (`workspace-command-plan-items.md`).
- The live line under a command answered in a direct message, an assistant talk or a discussion ("Will create: …" under /task in a DM, "Will ask before you leave" under /leave in a discussion) where Enter then refuses it: `ws_command_suggest()` now asks `ws_command_offered()` first (`workspace-command-live-line.md`).

## What read clean?
- Date words: `1.2` is 1 February on every site, `1/2` follows the site's order (docs/memory/core/typed-date-reader.md), a past day-month without a year is next year's (by design), Turkish capitals (`CUMARTESİ`, `SALI`, `PAZARTESİYE`), suffixes after an apostrophe, `+1hafta`, ranges over the new year and a range already begun.
- @-names with İ/ı/ş/ç in any case (`@İrem`, `@IŞIK`, `@ayşe:`), names with dots, the title cleaned after them; command names in capitals (`/GÖREV`, `/DURUM`).
- The gate and the runners: every write runner goes through the function its button uses, which checks the right again (`ws_personal_plan_save()`, `ws_scheduled_message_save()`, `ws_task_set_status()`, `ws_channel_add_members()`, `ws_channel_leave()`, `ws_channel_update()`); /invite and /recap check their gate in the runner too.
- /help and /help <name> (escaped with `h()`), /task, /assign, /done, /postpone, /status, /schedule, /away, /meeting, /topic, /search, the status and day suggestions all parse back. A double Enter is held by the composer's `busy` flag in `send()`.

## What was left?
- The day of /task and /postpone is the member's own; /plan, /remind, /schedule and /away read the site's (`reader-other-time-zone-hunt.md`).
- A time with no day in /task stays today's even once gone by (the task shows as overdue); only /remind and /schedule roll it.
- `14.00` (a time written with a dot) is neither a time nor a date and stays in the title.
