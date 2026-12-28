---
name: task-due-word-reader-day
description: Whose day "Today", "Tomorrow" and "(overdue)" of a task's due day are said by where a tag, a search result or a dashboard card names the task, and which readers keep the site's day
---

## By whose day does a mentioned task say it is due?
- By the reader's, as My Tasks (`ws_task_reader_today()`): the hover text of a task's tag, the card of a lone tag, the # list, the search's records, an approval's record. All are drawn from `ws_refs_resolve()`; the search's own task lines (`ws_palette_tasks()`, which `GET /workspace/search` calls too) ask the same helper.
- `ws_refs_task_day($viewer)` (`includes/workspace/refs.php`) decides: the reader's day only when the tag is drawn for the person signed in to the panel. Before #22645 every tag said it by the site's day, so a task under Today in My Tasks was "(overdue)" on hover for a person whose zone is behind the site's.

## Who keeps the site's day there?
- An assistant (`of_request`, `answers_in` on the viewer), also when it runs in the asker's own request; an application (`record_scopes`, `PG_API_ENTRY`); cron; a reader who is not the one signed in, as a colleague's bell line drawn in the writer's request.
- `ws_task_reader_today()` alone does not tell these apart: it knows the signed-in person, not whom a text is drawn for. Ask `ws_refs_task_day()` where a viewer is handed in.

## Is a mention's text kept anywhere?
- No: a message keeps the tag (`<#task:12>`), the words are drawn at each reading. Bell lines, forwards, the Markdown and Word files take the tag's name alone, never its due text.

## And the dashboard?
- The My tasks card (`dashboard/v2/cards/mytasks.php`) and widget 27 read one day for the due text, the late tone, the Today lane and "Today N/M done": the reader's.
- "Done this week" and the week card count moments and days of the site's calendar and keep the site's day.

Related: docs/memory/workspace/workspace-my-tasks-screen.md, docs/memory/workspace/workspace-dates-site-format.md
