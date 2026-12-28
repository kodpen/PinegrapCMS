---
name: job-post-with-cover
description: A job (the Site keeper's too) makes a post with its cover in one change: a cover that fails, the text first, two posts in one run, the alt text, what Undo takes (#22576)
---

## How does a job make a post with its cover in one step?
- It draws the cover (`draw_picture`, `draw_canvas`, or `draw_3d` with `draw_canvas`) and gives its id to `propose_record`: `files` {upload field: "m1"}. Post and cover are one change: one card, one Undo. The post is saved for later; publishing it is a change of its own.
- The text may go first: `propose_record` with `files` alone adds the cover to the record proposed last (`ws_assist_rn_args_on()`). A run cut by the token ceiling or the day's allowance in between still delivers the text, as a job delivers what it holds. The tool tells the assistant to do it in this order.

## Why could the Site keeper not do it?
- It reads no channel, the one it reports to included, and what a job makes lies in that channel's folder: its own picture was "no such picture in this job", the post was never proposed, and the answer still said it was ready.
- `ws_assist_made_closed()` (`assist_making.php`) opens to it a file in its job's own list that it made itself and that still lies in its report channel's folder. Moved elsewhere, made by somebody else, or asked for by a person: `pg_file_refused()` decides as before.

## What happens when the cover fails?
- As it is proposed (an unknown id, a field the form does not have, a photo that cannot be read): the record is proposed with the files that can be given (`ws_assist_rn_files_kept()`), and the answer names each one left out and why. A refusal of the record itself still proposes nothing.
- As the job applies it by itself: the record is made without it (`ws_assist_pictures_lay()`). A person's press waits with the reason, as before (`workspace-flows-assist-picture.md`).
- The job's sentence begins with "A picture could not be added to the new record.", as the assistant's own words may say that it is there: `pictures_left` in the job's config, `ws_assist_rn_left_said()`, `ws_assist_words_renew()`. A later cover for the same record takes the note away.
- A required upload field does not hold the record back: it is saved for later.

## What if the post itself is refused?
- A job whose last new record or product was refused, and which never proposed it again, says "A new record could not be made." first, whatever its assistant wrote ("the post is ready"): `record_refused` in the job's config, `ws_assist_rn_refused_said()`. The rule that holds an answer back (`ws_ai_holds_answer()`) sends it back once and does not stop a second false one.

## Two posts in one run?
- A second `propose_record` whose answers share none with the first is sent back: `another` true keeps both, false puts it in the first one's place. Before, it silently took the first one's place.
- `files` alone goes on the last one begun. The first steps aside in the turn's list as `record_new:create:<n>` (`ws_assist_rn_aside()`), so `ws_ai_propose_change()` is unchanged.

## Do the words and the alt text arrive?
- The public copy keeps the layers, so a `draw_picture` text stays a text layer and is drawn in each language as any picture's (`core/picture-text-record-rows.md`).
- The alternative text goes into the copy's description, as a photo's title does.

## What does Undo take?
- The record, and the public copy of its cover to the Recycle Bin when it still holds what was put and nothing on the site shows it (`ws_assist_picture_on_site()`: by id, and by name in the texts "Where used" reads). The made file under the job's card stays.

## What was tried?
- On a sandbox with the model's stand-in: a person's job and the Site keeper's, a cover drawn first and after, a broken one, two posts, one good and one bad file, the ceiling between text and cover, a 3D cover with `tools/drawing_3d_stand_in.php`, Undo. Tests: `tests/job_post_with_cover_test.php`.
- Not tried: `draw_canvas` with drawn SVG art (this server's Imagick reads no SVG), a real model.

Related: docs/memory/workspace/workspace-flows-assist-picture-fields.md, docs/memory/workspace/workspace-flows-assist-record-new.md, docs/memory/workspace/post-cover-from-canvas.md, docs/memory/workspace/site-keeper-overview.md
