---
name: deleted-agent-lines
description: What a deleted agent wrote stays under its old name on the guest page and the team's screen; what ws_agents_deleted keeps, and which lines of its application are an agent's
---

## What happens to an agent's lines when it is deleted? (#24022)
- They stay, for a guest and for the team, under the agent's old name with "AI agent" and "Deleted" beside it: text, files, pictures, live pages, polls. A person's reply to one keeps its quote, and a tag in an earlier message reads the old @handle.
- Before, a guest lost them all and the team read them as the application's.
- Owner decision: `workflow/decisions-made-schema-148.md`.
- The delete's question says so: "What it wrote stays under its name."

## What is kept?
- One row in `ws_agents_deleted` for each delete (step 11.0.471): `app_id`, `kind`, `handle`, `name`, `created_at`, `deleted_at`; written by `ws_agent_delete()`. No personal data, no picture, no role. An agent without an application has none, and agents deleted before the step have none.
- It outlives the application: its lines keep the name after `api_apps` loses the row.

## Which lines of an application are an agent's?
- The application goes on as an ordinary connection after the delete, and a guest must not read those lines; it may also be made an agent again. So each agent has an era, `created_at` to `deleted_at` (`ws_agent_eras()` in `includes/workspace/deleted_agents.php`, pure). A line in an era is that agent's; a line between two is the application's: hidden from a guest, "(application)" to the team, also while it has a new agent.
- Lines before the first agent are read with it, as they were while it lived. Of two agents at once the one made first names the line; none is lost while the other goes on.
- Seconds: a line of the second of a delete, or of a later agent's making, counts as the application's. A row read without `created_at` is not shown where an agent was deleted.

## Who asks the time?
- A guest: `ws_guest_agent_times()` (application => stretches of time) goes into `ws_guest_lines_sql()`, `ws_guest_line_sender()` and the file, page and quote reaches. A new guest read takes it, never the keys of `ws_guest_agent_apps()`; its SELECT carries `created_at`.
- The team: `ws_app_sender($app_id, $at)`. Give the time of what was written (message, emoji, tick, vote, mark, task note, forward); without it the application is named as it is today. An agent's memory entries and notes name the application.
- Tags: `ws_agent_deleted_refs()` for a drawn message, by its time. A place that draws tags without a message's time (an excerpt, a push) reads the living agent's, else the last deleted one's.

## What is as it was?
- A site where the files landed before the upgrade reads and deletes as before (`pg_schema_has()`). Claude and Pinegrap AI, whose rows are never deleted, and a paused agent.
- Speed: one small read more a request, none a line.

Tests: `tests/workspace_deleted_agent_lines_test.php`.
