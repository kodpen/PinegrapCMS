---
name: notes-census-hunt
description: Bug hunt of My Notes and of the personal plans the calendar census shaped (2026-12-17): a racing note save, Close during a save, own plans lost to a row cap; what read clean
---

## Which area was it?
- My Notes: `startNotes()` in `assets/js/workspace.js` (save, poll, open, delete, leave), `workspace_channel_notes.js`'s Edit window, `ws_note_save()` and its checks in `includes/workspace/notes.php`, note media and the missing-media card.
- Personal plans as the PC1 census shaped them: the gate, its readers (`personal_plans.php`, `api_personal_plans.php`, `calendar_sync.php`), reminders, Add to my calendar (`personal_plan_mail.php`), erasure and account deletion.

## What was fixed?
- Two saves of one note racing (two tabs, a save and an API write) both passed the stale check and the second wrote over the first. `ws_note_save()` now writes `WHERE id AND revision = <read>` (`ws_note_update_where()`); no row matched is a conflict (`ws_note_update_outcome()`), answered as "… changed this note meanwhile." The version is kept only after the write. Test `test_workspace_notes_revision_write_guarded`.
- A channel note's Edit window closed while its Save ran did not ask (the save had cleared `dirty`); a save that then failed lost the words with the window. Close now waits for the running save (`sending`), then closes or asks. Test in `tests/workspace_note_head_test.php`.
- The Google/Outlook writer and GET /workspace/personal-plans read own plans from `ws_personal_plans_between()`'s 1000-row query that also held every plan opened to the person, then kept their own: past the cap own plans were left out, and the writer deleted them from the person's calendar. `$own = true` reads own rows alone (`ws_personal_plans_reach_sql()`).

## What read clean?
- `savedToLeave()` before another note, New note, My highlights, Import; the poll skipping while dirty or saving and checking again on its answer; deleting another note keeping the open note's save; the beacon on leaving.
- The plan gate (team rule for owner and reader, people list), reminders claimed by `reminded_at` and told only to an owner still on the team, the inbox line read back through the gate, Add to my calendar only for a mail whose channel the person may read, one plan a conversation, erasure setting `contact_id` 0, account deletion removing plans, people rows and inbox lines.
- `db()` ends the request on a failed query (`pg_db_run()` → `output_error()`), so its writes are not taken for a success.

## What was left?
- Two quick row clicks in My Notes: if the first note's answer comes last, it opens instead of the second. Harmless, the list and address follow the note shown.
- A meeting's task tags (`meetings.php`) written while the person saves the same note meet the new guard and are dropped as a conflict, no longer written over the person's words.
