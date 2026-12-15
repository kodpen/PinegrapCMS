---
name: agent-wake-hunt
description: Bug hunt of an app agent's scheduled wakes and its model/context report (agent_wake.php, agent_report.php, the wake brief, the usage mark): the five faults fixed, what read clean, what was left
---

## Which area?
- `includes/workspace/agent_wake.php` (/wake, `GET|POST /workspace/agent-wake`, the channel wake route, the general job's wakes), `includes/workspace/agent_report.php` (`POST /workspace/agent-report`, its readers, the brief's ask) and the wake part of `ws_agent_brief()`. The report was hunted before (`agent-report-hunt.md`), the reply marks too (`agent-feedback-hunt.md`). Tests: `tests/workspace_agent_wake_test.php`, `workspace_agent_card_test.php`.

## What did it fix? (#15459)
- An agent whose only channel was archived was woken on every due time, and its answer was refused there: an archived channel takes no message. The wake and its brief now count only channels that are allowed and not archived (`ws_agent_wake_channels_from()`).
- A flow job's request waiting for the agent (no message, no task) was taken for an unclaimed wake and held the schedule's wakes until it was claimed. Only a row carrying the wake's state holds the next wake now.
- A window reported at 90% or more kept its amber mark on the card, the Activity tab and the @ menu after its reset time had come. A window past its reset time keeps its reported percent and is not marked (`ws_agent_card_window_high()`).
- A wake's brief named the first of the agent's channels by name as the one its answer goes into; added to another channel since, that was the wrong one. It names the request's own channel by id.
- `/wake @agent at tomorow 09:00`: a word before the time that read as no day was dropped, so the wake was set for today or tomorrow at 09:00. It is refused with "Say when".

## What read clean?
- The interval words and their limits, the note's 250 characters and its quotes, `every` moving on from the due time or from now after a gap, the one-time wake clearing itself, the conditional UPDATE that makes one wake for overlapping ticks, the hourly brake, the push knock.
- The API's "exactly one of every, at, off", `at` already gone refused, the dry run before the write, the person's channel route and its refusals.
- The report's check, the stored object, the model and context with an answer, the brief's ask when the report is an hour old or names no model, the card's words and their age.

## What was left?
- An `at` far past 2106 is not refused: the column holds it up to then.
- A paused agent's wake that came due while it was paused fires once on resume.
