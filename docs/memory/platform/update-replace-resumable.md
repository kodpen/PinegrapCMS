---
name: update-replace-resumable
description: The replace step of an update, Repair and the rollback in 20 s calls: phases, signed state, who may go on, the claim between calls, a cut call, what a given-up run leaves
module: update
---

## Why is the replace step cut into calls?
- One request unpacked, proved, compared and placed the whole package; a proxy cut it on a slow server (HTTP 524 after 125 s, #18285) and every new try began from nothing. The backup step had the same fault (`update-backup-resumable.md`).

## How does one call work?
- `pg_extract_archive()` with `seconds` (`pg_update_replace_step_seconds()`, 20). The first call only starts the run and answers its id. Phases: `unpack` (unpack, prove, compare one entry), `check`, `take`, `beside` (`.pg-new`), `ready`, `place`. A call stops between two units; `seconds` 0 runs to the end.
- The answer is `status` success, `done: false`, `run`, `part`, `wait` and the progress line; the screen calls `step: "replace"` (or `software_rollback`) again with `run`.
- `place` is never split: renames, proof, build record and notice in one call that begins with its whole time and has `ignore_user_abort(true)`. `versions.php` stays last.
- The run ends (`pg_extract_archive_end()`) after the caller's records, so a call killed in `place` or before the build record goes on: files already renamed are proven, the rest is renamed.

## What if a live file changes between two calls?
- `ready` looks at every live file's size, times and inode again. One that differs, or was written within two seconds of the look, is compared again; one that was the package's and is no longer is unpacked again. After five such rounds the run is refused.

## Who may go on with a run?
- The state (`.pg-update-state` in the staging folder) is signed with a secret of the person's session (`pg_update_run_key()`), saved every two seconds and at the end of a call. Damaged, another session's, run's, package's or order's: refused with nothing changed. Role and form token are asked on every call.

## How is a second run kept out?
- Within a call by the `flock` on `data/temp/update_files.lock`; between calls by the claim `data/temp/update_files_run.json`, in force for `PG_UPDATE_RUN_IDLE` (120 s) after its last work. The same session starting again gives up its own run at once.
- The claim also keeps the answer of a finished run, for a screen whose last answer was cut.

## What happens to a run nobody finished?
- Site Log: "The replacement of the software files started at … never finished", once, when Software Update or Repair Software opens or the next run starts.
- The check step and the next run remove its staging folder, `.pg-new` files, new folders, package and rollback folder. One stopped in `place` is left alone by the check step: only a whole run mends it.
- A `vendor_update_*.zip` of a run that never reached the replace step goes after a day.

## What does the screen do with a cut call?
- `window.pgUpdateGoOn` (`pg_update_steps_script()`) tries it three times more (5, 15, 30 s), then says that what was done is kept: the same button goes on. After a page reload the update starts from the check. A 503 of the new code means the files are in place: it goes to the upgrade.

## What was not run?
- Windows, Cloudflare, the download step with a real signed release.

Tests: `tests/update_replace_resumable_test.php`.

Related: docs/memory/platform/update-replace-window.md, docs/memory/platform/update-backup-resumable.md, docs/memory/platform/update-rollback-installer.md
