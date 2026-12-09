---
name: picture-text-animation-screens
description: Plan picture-text-animation, screens in words: an animation's Languages list, its row in the queue view, the Pictures group's badge and notes; each look is asked of the owner
---

## How are the looks settled?
- Owner (2026-12-09): each screen's drawing is asked of him as a question with options in the agent channel. What he picked is written under each screen; a step draws what this file says (`workflow/screen-described-in-plan.md`).
- Every part is copied from the Design examples screen and keeps `ui/screen-composition-rules.md`; nothing below adds a new kind of control.

## The Languages list of an opened animation (PA3)
- The "Languages" button of the Artifact Canvas's top bar (`core/picture-text-translation-draw.md`) is also shown for an animation opened from Files whose words are in the store.
- The same box and rows as a still's: per language a thumbnail, the state, "{n} of {m} texts translated", Draw; "Draw all" below.
- The thumbnail is the copy's first frame with a small play mark at its corner; pressed, it opens the copy in a new tab, named "Open the animation: {name}".
- While a row is made its state line gives way to a progress bar with "Frame {n} of {m}", then "Encoding…", then "Saving…", and Draw becomes Cancel. Cancel keeps nothing and the row returns to its state.
- "Draw all" makes the drawable rows one after another; the rows not started yet read "Waiting".
- An animation saved before its save was kept reads "Save the animation again to make its language copies." and has no Draw.
- The box's note says a language's animation is made from the last saved animation, and that a text is corrected by hand on the canvas it was made from.
- At 360 px the progress and Cancel go under the name, never cut.
- Owner (2026-12-09, poll 86, drawing in agent channel message 1298): the progress is a bar under the row (the editor's `.pgie-exbar`), not a ring over the thumbnail.
- As drawn: an animation's rows have no "Correct by hand"; the state pills keep a still's words; while "Draw all" runs the foot reads "Animations being made: {n} of {m}. Keep this window open."; the line of an animation saved before is one note above the list, its rows without Draw. Turkish of the count: "Kare {n} / {m}".

## An animation's row in the queue view (PA4)
- The view of "Draw the waiting pictures" (`core/picture-text-translation-queue.md`) keeps its rows: name, language, why it waits, a pill.
- An animation's row adds its kind and length after the name ("GIF, 4 s", "Video, 12 s") and, while it is made, the same progress line under it.
- New ends beside a still's: "Too large to copy" with "Save the animation smaller in the Artifact Canvas." and its "Edit in the Artifact Canvas" link.
- Stop and Continue as today; the count left reads the same.
- Owner (2026-12-09, poll 87, drawing in message 1299): the progress is a thin bar (`.progress`) under the row with the frame count, not a percent in the row's pill. "Too large to copy" is an amber pill.
- Met on the screen: at 360 px a row's note line is cut with an ellipsis today; PA4 fixes it (`workflow/screen-step-fixes-what-it-meets.md`).

## The Pictures group of the Translations screen (PA6)
- A text's badge naming an animation carries the film icon (`bi-film`) in place of the picture icon; its title is "Edit this animation in the Artifact Canvas".
- The group's note adds one sentence: an animation or a video is made by an open panel, a long one only on "Draw the waiting pictures".
- Owner (2026-12-09, poll 88, drawing in message 1300): "Evet, böyle"; the badge of a gif, mp4 or webm file takes the film icon.

## Which labels are new?
- All through `lang()`, Turkish with `php tools/tr_add.php`: the lines quoted above. "Görseller" stays the group's Turkish name.
