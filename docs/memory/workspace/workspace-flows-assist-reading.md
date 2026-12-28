---
name: workspace-flows-assist-reading
description: What the assistant job of a flow box reads beside records: files, pictures, modules, reports, site, posts, flows, mail, messages; the area each stands under, whose rights hold, sizes
---

## What can a flow's assistant job read?
- What an assistant window reads, each tool under the area of the box that holds its records (`workspace-flows-assist-areas.md`), in the name of the person the flow runs for. Code: `includes/workspace/assist_reading.php`, tests `tests/workspace_assist_reading_test.php`.
- `ws_assist_reading_rows()` is the map: tool, or tool and kind, to its area. `files`: read_file, view_image. `records`: posts, forms, submissions. `workspace`: flows, flow runs, mail, messages, calendars, plans, memory.
- `read_site` and `read_report` go kind by kind: pages, menus, visitors and SEO under `page_info`; not found addresses and short links under `redirects`; comments, files and products under their own.

## What of a kind that no area holds?
- Orders, store settings, accounting, bookings, volunteers and campaigns (`own:<about>` in the map): read with nothing but the person's own rights, and the job record says so in words. A new kind without a row is one of these too: give it its area.
- `own:watch` (`read_watch`: alerts, firewall counts, backups, missing pages, scheduled jobs, sign-in counts, file integrity, update state) is given only to a job whose box names its kinds: `watch-reads.md`.

## Who is asked, in which order?
- `ws_assist_reading_run()`: `ws_assist_gate($job, '', 'read', 0, array(), $area)` first; an area that is Off refuses, the model is answered and the record gets "Outside its permission". "Reads", "Proposes" and "Applies" read alike.
- Then the window's own reader with the person as asker: a folder, mailbox, channel or record they may not open answers as if it were not there. A closed or disabled account ends the job before the model is called; a role lowered while the job runs narrows the next reading.
- Narrowing and "Do not touch" lower changes, never a reading (`workflow/decisions-made-workspace-86.md`).
- What was read reaches the model as data between the marks the windows use, never as an order.

## When does the model get these tools?
- By the words of the instruction (`ws_assist_reading_groups()`) or by `load_tools`. The words are narrower than the windows': "blog" or "page" speaks of the records a job reads anyway, and with the windows' words nearly every job would start with all of them.
- First step of a job: 11,310 characters before, 11,312 after (about 5,140 tokens at 2.2 characters each; JSON characters as in `workspace-ai-step-size.md`, 2026-12-26). Every reading tool at once is about 28,000 characters; the five making tools (`-made.md`) add 89 as names in `load_tools` and about 20,300 when loaded.
- A kind whose area is Off is left out of the tool's list; a tool with no kind left is not offered.

## What does the job record show?
- A log line `looked`: "Looked up · Reports: Redirects". A watch reading says its kind ("The site's own watch: Last Backup"); neither it nor a Site keeper's reading speaks of the box's Permissions tab (PR 22711). The figure "looked at" counts the records the job works through, so a reading does not raise it.

## Which assistants?
- Pinegrap AI and the model assistants, by the same loop. Claude's brief names none of these: it reads through its own application's scopes, as before.

## What is left out for good?
- The rows of kind `job` in `ws_assistant_window_kinds()` hold each reason (`assistant-windows-list.md`): the screen and the open canvas, the person's own plans, a message to Kodpen, a voice message, a channel's pins and topic, the Studio's Console, find_screen.
