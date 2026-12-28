---
name: workspace-task-read-saves
description: The task read page's saves (#12491): only the latest answer draws, on its own task; the due time waits for a day; words the task did not take stay in their box (#17591)
---

## Which answer draws the page?
- Only the latest value save's (`saves` in `assets/js/workspace_task_read.js`), and only while the shared drawer still shows that task (`stillShown()`); a tick (`ws_task_tick`) or an item added (`ws_task_item_add`) the same. The list is told (`drawer.changed()`) either way.
- Why: before #12491 a late answer drew the old task over another task or New task opened since, and an older answer drew the page from before a later save, so the next person ticked in the picker dropped the one before.

## What does the due time do before a day?
- In the Due picker, a time typed while the task has no due date waits in the picker and is written into the hidden form with the day chosen, then saved once.
- Why: written at once, it rode along with the next value saved (a priority, say), and the store kept a due time with no date.
- The due date emptied ("Clear", "No date") empties the due time with it (#15288): before, the store kept the time with no date, and the next day chosen brought the old time back.
- The day the field holds already (a day, a quick date, "No date" on an empty date) closes the picker and sends nothing, as a menu row of the value shown does; a clash check no longer asks "Save it anyway?" for no change (#15288).

## What happens to words the task did not take?
- Refused by the store, stopped by a leave, "No" to "Save it anyway?" or a request that never arrived (`notSaved()`): the form is drawn from the stored task, and the description's open box is carried over that drawing as it was (`wordsKept()`, `writeOn()`): words, tags, undo, scroll, caret and `lateFiles`. The reason stands under it; after a clash question it is the check's own sentences.
- The same when another value (a chip, the title, a record) is refused while the description is open, when Repeat or Remind is closed without Save, and at "Show all n" notes.
- A title stays typed in its box too. Leaving it does not send a refused one again (`wsTrSent`), or every click elsewhere would bring the refusal back; Enter does, Esc gives it up.
- A note begun in the foot stays over every drawing of the page through `redraw()`, saved or refused.
- A value chosen in a picker (day, person, priority, estimate, repeat, reminder) goes back to the stored one, its reason under the chips; a number typed for the estimate or a reminder goes with it.
- A failed request says "Something went wrong. Please try again.", not the browser's English "Failed to fetch".
- Why: before #17591 the page was drawn from the stored task alone and the typed words were gone.
- Another value saved never writes the description back (`workspace-window-left-open.md`); only when two people both changed the description does the last save win.

## What does a refused tagged record show?
- The store's sentence under the Tagged records search, with that part open; the focus comes back to the search (`data-ws-tr-key="refs"`). Before, the chip just went back without a word.

Related: docs/memory/workspace/workspace-task-read-page.md
