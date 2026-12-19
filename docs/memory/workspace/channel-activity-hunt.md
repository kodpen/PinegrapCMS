---
name: channel-activity-hunt
description: Bug hunt of the channel Activity tab (2026-12-19): what was fixed, what read clean, what was left
---

## Which files were hunted?
- `includes/workspace/channel_activity.php` (`ws_channel_activity()` and its parts), `channel_activity_repo.php`, `assets/js/workspace_channel_activity.js`, the panel action `ws_channel_activity` (`channel_agents_panel.php`) and `GET /workspace/channels/{id}/activity` (`api_channel_reads.php`). Tests: `tests/workspace_channel_activity_test.php`, `workspace_channel_activity_js_test.php`.

## What was fixed?
- An agent question answered today stood under "Decisions today" as the bare question ("Which database?"), with no answer. It now reads as the brief's decision line, "question — answer (who)" (`ws_channel_activity_answered_text()`, `ws_agent_question_decision_line()`); its answer is read for the three shown only.
- "n more" under "Waiting for a person" stopped at 100 open polls and 100 open approvals: the rows were read with LIMIT 100 and the rest counted from them. A kind read to `WS_CHANNEL_ACTIVITY_WAITING_READ` is now counted with COUNT(*); `ws_channel_activity_waiting_people()` takes the total.
- A channel with only a repository link drew a Requests block of four zeros. The screen leaves it out where the read has no agent (`activityRequestsShown()`); the API answer is unchanged.

## What read clean?
- Reach: the panel action needs a team member and `ws_action_channel()` (a direct message and an assistant talk refuse the unclassed action); the API refuses a mailbox room, a direct message and an assistant talk outside their routes, and a channel the reader may not read. A private channel's link, project from the link and repository numbers go to its members only, not to a staff inspection.
- "Today": every part takes `strtotime('today', $now)` in the site's time zone (`init.php` sets it); each read recomputes it, so a day change while the panel is open shows on the next read.
- Requests count every request of the channel's agents, any channel; the oldest's message is linked only in this channel. A held request's asker and note only in this channel.
- Waiting: closed, expired, withdrawn and deleted items and items before the channel's era floor are left out; oldest first.
- Repository: only the GitHub application's own lines by its id, deleted left out, the newest 5,000 messages, several links combined (`channel-activity-repositories.md`).
- The read makes no query in a loop over messages or agents; the API answer matches `WorkspaceChannelActivity`.
- The screen: one panel state at a time; `mount()` and `forget()` stop the timers; an answer for a stopped panel or another channel is dropped; the sync's read is braked to once in 15 seconds; every text through `h.t()` and `textContent`; outside links only `https://`.

## What was left?
- Plan usage shows a window once per name, percent and reset time, so two agents of one plan that reported different percents show it twice: decided by its test, not changed.
- Requests of an agent count its requests in every channel, as the agents block does: a design of the agents block, not changed.
- The Decisions tab's count badge counts decision lines only, while its list and the Activity tab count answered agent questions too: outside this hunt's files.

Related: docs/memory/workspace/channel-activity-tab.md, docs/memory/workspace/channel-activity-repositories.md
