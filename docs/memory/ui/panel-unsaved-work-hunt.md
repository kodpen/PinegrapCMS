---
name: panel-unsaved-work-hunt
description: Bug hunt of work left unsaved in the panel and the Workspace (2026-12-22): leaving, an ended session, a refused save, a double press; what was fixed, what read clean, what was not tried
---

## What was fixed?
- Leaving a changed form asked only on the product, offer, layout, code and Translations screens; now every posted form (`form-keeper.md`), Site Settings and an open Workspace form drawer.
- Save after a sign-out, or offline, went to the sign-in page or the browser's error page and the typed text was gone; it stays now, with a dialog.
- A second Save after 3 s on a slow server was sent as a second record.
- A box ticked by default (a campaign profile's "Enabled", the checkout's opt-in) came back ticked after a refused save although it was unticked: `liveform` marks a posted form (`__posted`).
- Site Settings loaded the page again 3 s after a save refused for an ended session, over the typed values.
- Workspace drawers (New task, poll, event, mail, plan, group …) and a Data table's row drawer dropped a typed text on Escape, the cross or a press beside them.
- A double click on "Create the task" made two tasks: `api()` gives the same `*_save` its first answer for a second, and a closing drawer takes no presses.
- My Notes let the page go after a failed save without a word.

## What read clean, in the browser?
- A refused save on about 70 create and edit screens keeps every field, rows and rich text included, with the message at the top or under the field; "Go back" from a full-page error keeps them too.
- An untouched form, or one only clicked and tabbed through, leaves without a question on about 190 screens. Tab in a code field writes spaces and is a change.
- Two saves at once and Enter twice make one record; Back after a save sends nothing.
- A channel message keeps its text after a sign-out; a task's description asks on Escape; Site Settings asks on Escape and on switching.

## What was left?
- Edit Page: "Waits for a reply" and "WhatsApp Message to Submitter" go back to the stored value after a refused save (an issue; the files were held).
- Page Design Studio, a new design: asks on leaving although nothing was changed (an issue).

## What was not tried?
- A file larger than the server's limit, two people on one record, Safari and Firefox, the browser's back/forward cache (off under automation), Artifact Canvas, the flow canvas, a call, the File Manager's file window, the ERP invoice after it is issued.

Related: docs/memory/ui/form-keeper.md, docs/memory/ui/send-once-screens.md
