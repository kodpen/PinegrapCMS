---
name: site-keeper-days-hunt
description: Bug hunt of the Site keeper from its set-up to its removal, without publishing (2026-12-28): what was fixed, what was walked and held, how to move a sandbox's clock for it, what was not tried
---

## What was wrong and is fixed (PR 22711)?
- The summary, the trial week's mail and the month's estimate lost every run before the last change of the permission (`site-keeper-summary.md`).
- The ready duty "Answer the comments" waited for an event that does not exist (`site-keeper-alone-list.md`).
- A duty that only watches got `read_record` with an empty list of kinds, and a prompt that named kinds it may not read (`site-keeper-reads.md`).
- A run's record said the same words for each thing a watch duty looked at (`workspace-flows-assist-reading.md`).
- The mails led to the settings pane, not to the keeper's screen (`site-keeper-report.md`).
- A run cut at its ceiling read "Not verified" in place of the figures, and "It wanted something its permission does not hold" (`site-keeper-ceilings.md`, `keeper-runs-screen.md`).
- A run paused half-way said that the asker had left the workspace (`site-keeper-allowance.md`).
- With an assistant whose test holds no more the screen said "On" with a next wake (`keeper-running-screen.md`).

## What is open?
- #22742: a provider's outage counts as three failed runs. #22743: a dismissed change is made at the next wake. #22744: small words around the runs.

## What was walked and holds?
- Set-up in Turkish and English, a manager refused, a changed plan showing its difference, the trial week, the second check, an Undo and its lesson, the pause after two undone runs.
- Wakes: at its time, by an order's event, a single wake, three jobs at the same second (one run), four days asleep (one run a duty), both clock changes of 2027 (no hour twice, 09:00 stays 09:00), the day's share used up (one mail), a failed test (no run, one mail).
- A person changing the record between the proposal and the write: their text stays and the change waits. A duty or the whole keeper taken away in mid-run: nothing is written.
- The person who allowed it loses the role or is deleted: the duties go on, and what is told goes to the other administrators.
- After the removal: read for 30 days; then no text of a duty, note or permission is left in any table, only the log, the channel's cards and the runs' bare rows.

## How is a month walked on a sandbox?
- `faketime` with a file for PHP, and `init_connect` with `SET timestamp` for MariaDB: with PHP's clock alone the alerts and the last runs are wrong.
- `job.php` alone does not carry a waiting request on: call `workspace_recurring_job.php` after it, else a job looks stuck.
- A command-line request needs a `SCRIPT_NAME` below the software's folder, or it stores a wrong path for the site's links.

## What was not tried?
- Publishing (walked apart), an application agent or a model assistant as the keeper, a real provider, the month's end of an allowance, quiet hours for `customer_mail` and `publish`, "Mend the pages".

Tests: `tests/site_keeper_summary_test.php`, `tests/site_keeper_allowance_test.php`.
Related: docs/memory/workspace/site-keeper-overview.md, docs/memory/workspace/site-keeper-wakes.md
