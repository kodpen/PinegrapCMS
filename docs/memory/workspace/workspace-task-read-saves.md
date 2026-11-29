---
name: workspace-task-read-saves
description: The task read page's saves (#12491): only the latest answer draws, only while the drawer shows that task; the due time waits for a day; a refused tagged record says why
---

## Which answer draws the page?
- Only the latest value save's (`saves` in `assets/js/workspace_task_read.js`), and only while the shared drawer still shows that task (`stillShown()`); a tick (`ws_task_tick`) or an item added (`ws_task_item_add`) the same. The list is told (`drawer.changed()`) either way.
- Why: before #12491 a late answer drew the old task over another task or New task opened since, and an older answer drew the page from before a later save, so the next person ticked in the picker dropped the one before.

## What does the due time do before a day?
- In the Due picker, a time typed while the task has no due date waits in the picker and is written into the hidden form with the day chosen, then saved once.
- Why: written at once, it rode along with the next value saved (a priority, say), and the store kept a due time with no date.

## What does a refused tagged record show?
- The store's sentence under the Tagged records search, with that part open; the focus comes back to the search (`data-ws-tr-key="refs"`). Before, the chip just went back without a word.

Related: docs/memory/workspace/workspace-task-read-page.md, docs/memory/workflow/bug-hunt-areas-task-read.md
