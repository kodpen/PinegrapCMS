---
name: ai-reads-hunt
description: Bug hunt of what Pinegrap AI reads (read_site, read_module, read_file, pictures, channel tools), 2026-12-22 (#17553): eight faults fixed, what read clean, what was left
---

## What was fixed? (#17553)
- Calendars: a user-role person was read every calendar, its events, the event locations and an event's reservations, not the calendars assigned to them. The helper under the handler read the calling application, which a panel request has not, and an empty owner has role 0. Bookings the same: a staff member was read every colleague's.
- A picture of a channel closed to Pinegrap AI was shown when a request named its message or view_image asked for it.
- A file's text between 12,000 and 20,000 characters lost its end while the answer was built as whole, so a change could write the part back as the file.
- A long list lost its last rows and its cursor in the 12,000-character cut of a tool answer.
- calendar_events left out the last day asked.
- The kinds translation_jobs and translation_job_items were refused to everybody, as "you may not open this in the panel": they are Claude's queue. translation_updates reads the jobs of every engine.
- A picture of too many pixels ended the request when it was decoded.

## Why did the tests not see the first two?
- They looked for `api_current_app()` in the handler alone. `workspace_ai_module_reads_callerless()` now follows its helpers four calls deep; a new read whose helper reads the caller fails there until it is given the owner.

## What read clean?
- Scope order (application, then person), the closed-channel refusal and the offers (MCP alias, flow job, Studio request) of read_site and read_module.
- No store or content handler reaches the calling application; the forms, campaigns, volunteers, quote templates and plans row functions pass the asker down.
- Gift card codes (four digits), cart quote links and booking manage tokens never reach a row; an order carries no card number.
- Orders as the Orders list opens; the `to` day of the accounting, booking and volunteer reads; memory of a channel the asker may not read; the channel tools' rule and their own-message check.

## What was left?
- A phone photo is shown on its side: the orientation is dropped when the picture is encoded again (issue #17554).

Related: docs/memory/workspace/workspace-ai-read-module.md, docs/memory/workspace/workspace-ai-read-site.md, docs/memory/workspace/ai-read-file.md, docs/memory/workspace/workspace-ai-channel-images.md
