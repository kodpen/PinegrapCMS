---
name: phone-preview-hunt
description: Bug hunt of "Preview on a phone" (#16542, 2026-12-18): what was fixed, what read clean, what was left
module: prototype_phone
---

## What did the hunt fix?
- A second press of "Preview on a phone" on a page for signed-in visitors drew the lock and "Make a team link" again, though the person's team link still lived. The endpoint now answers that team link (`pg_proto_phone_team_found()`: the person's live team phone link whose start page is still a draft); the lock shows only while there is none.
- A page removed from the design ("This page is no longer in the design.") opened the page list with another page ticked and marked as the one shown (the viewer's fallback page, which is not drawn). `pg_proto_phone_shell_html()` now ticks no row for a `gone` body.

## What read clean?
- Finding the link again: one per person, design and audience; an ended, expired or unknown link is not picked; a link whose start page left the drafts or went behind a sign-in is ended and a new one made.
- Ending: `prototype_phone_end` only for the person's own phone link; ending one already ended answers success; the design's delete revokes it.
- Moving a page to the Recycle Bin, publishing it, moving it in the explorer or through the API all move `page_timestamp`, so the phone redraws and shows the page gone; a page deleted outright gives the watch's 404.
- The watch: signature, binding to the session, the hour's stop, the 404 for every link that does not open; the script asks only while the tab is seen and stops after a second 404.
- Rights match "Share prototype" (roles 0-1, any visual design). Every string of the window and the phone has its Turkish line.

## What was left?
- A save in the same second as the phone's redraw is not seen (`page_timestamp` counts whole seconds); a folder's access changed after the drawing is not seen until the next save.
