---
name: picture-text-animation-queue
description: An animation's copy in "Draw the waiting pictures" and the background draw (PA4, #14709): kind and length, progress, Stop keeping nothing, too large to copy, the bound of frames times pixels
module: picture_translation, output
---

## What does an animation's row show in the queue view?
- `translations.php?group=pictures&draw=1` reads `pg_picture_tr_queue_kinds()`: the queue's rows with `animation` (`pg_picture_tr_queue_kind()`: format, label GIF / APNG / WebP / "Video", seconds of every scene back to back by `pg_picture_motion_total()`, key) and `large`. One more query (`pg_picture_tr_queue_kinds_sql()`), only when a row is listed.
- The row: the film icon (`bi-film`), "{kind}, {n} s" after the name (`pg-list-row-time`), and while it is made a line "Frame {n} of {m}" / "Encoding…" / "Saving…" over a 4 px `.progress.pg-pq-progress` (owner, poll 87). An animation's Edit button has no language view.
- The note line is a block of its own under the row's text (`data-pq-note`), out of the 2-line clamp of `.pg-list-row-text`, which cut it with an ellipsis at 360 px before.

## What do Stop and Continue do with an animation?
- Stop calls the copy's `watch.cancel()`: the renderer ends after the frame in hand, before the file is sent, so nothing is kept; `drawWaiting()` answers `stopped` and the row waits again (`afterDraw()`), counted in "Stopped: {n} left". Continue makes it again from its first frame.
- Once the file is being sent it is kept, as in the Languages list.

## When is a copy too large?
- Before the frames, `makeAnimationCopy()` asks the renderer's estimate (`animJob(set, true)`, the Save animation dialog's numbers) and checks it against `animationLimit` (`M.animFits()`, the test `M.animSmaller()` starts from). Over it: `{ status: 'large' }`, "Save the animation smaller in the Artifact Canvas." (`langAnimLarge`); the Languages list shows that line as the row's error.
- `drawWaiting()` then posts action `picture_language_large` {file_id, language, stamp} (`pg_picture_tr_large_answer()`): the source's right and stamp checked (409 when saved meanwhile), the animation's document hash kept in `data/temp/picture_large_<md5(database@host)>.json` (`flock`, at most 500 files). No table.
- A row whose source still has that hash is `large`: the queue view ends it at once (amber "Too large to copy", the note, "Edit in Artifact Canvas") and counts it among "could not be drawn"; the footer's tag leaves it out. A new save changes the hash, so it is tried again. A data/temp swept by Cleanup costs one estimate more.

## How does the background draw take animations?
- `pg_picture_tr_auto_tag()` reads `pg_picture_tr_queue_kinds(200)`: animations are in again, marked `anim: 1` in `data-rows`; too large ones out. The server's job still leaves an animation's row (its switch in `pg_picture_tr_queue_sql()` is the server steps').
- `picture_auto.js`: stills first, then animations, each in the queue's order (`order()`); at most one animation taken in a page view (`animTaken()`); an animation is drawn with `{ watch, bound: BOUND }`.
- `BOUND` = 100 million frames times pixels (`M.languageAnimWork()`): about 25 s of a 480 x 270 GIF at 30 fps, 7 s of 720p video at 15, 1.6 s of 1080p at 30; about a minute's work on a mid-range laptop. Over it `drawWaiting()` answers `later` before making anything; it waits for the queue view, and the next animation may be tried.
- Hidden while it is made, the copy is given up (`watch.cancel()` on `visibilitychange`), nothing kept; a still still finishes the row in hand.
- The Pictures group's note says so: "An animation or a video is made by an open panel too; a long one only on "Draw the waiting pictures"." (PA4 wrote it; PA6 adds no second one.)

## What is left?
- Every animation row waiting keeps the waiting mark, so the footer's queue query runs on each panel page until it is made or saved smaller.

## Where is it tested?
- `tests/picture_auto_test.php`: the order among stills, the bound, the stop that keeps nothing, a too-large row not tried again (kind, record, tag, view).
