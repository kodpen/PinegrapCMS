---
name: integrity-false-alarm
description: The files-changed alert on a site nobody touched: files put in place without the updater, GitHub not answering, a check overtaken by an update; when the check says "not known" instead
module: system_status
---

## Why did the alert speak where nobody changed anything?
- Files replaced without the updater (git pull, FTP, a backup) while GitHub had been asked within the hour, or did not answer: the files were compared with the cached tree of the build before and hundreds were reported. Reproduced with the packages of 24 and 27 Dec 2026.
- A check that began before an update went on reading while the files changed.

## What is the rule now?
- More than `PG_INTEGRITY_BUILD_OFF_MAX` (10, the Security Scan's limit) files off: GitHub is asked at once which build they are, also inside the hour of its last attempt, and the files are compared with that build's list. Equal is green, else red (architect, 2026-12-28).
- GitHub does not answer: red as before; the Site Log line and the alert add that the list on hand may be of an older build (`older_list` in the state file, `partial` in a tree whose search ended early).
- Asked so once for each state of the files (`pg_integrity_files_state()`: names and content of those that are off) and `PG_INTEGRITY_EARLY_ASKS_MAX` (2) times an hour: a search may be 17 requests, and GitHub answers 60 an hour to an address without a key.
- Up to 10 files: red at once, GitHub asked within its hourly limit.
- `pg_integrity_build_stamp()` is read before and after the comparison; when it differs, or a replacement is running, the last answer stands and nothing is kept.

## What of a git checkout, whose files no tag carries?
- `pg_integrity_checkout_commit()` reads the commit it names; GitHub says whether that lies on `development` or `main` of the software's repository (`pg_integrity_commit_is_ours()`, compare with `behind_by` 0, so a fork's commit or a work branch's does not pass). The files are compared with that commit's list: equal is green, one file off is red (architect, 2026-12-28). Two requests.
- Files that are not that commit's are compared with the tags as everywhere: a checkout updated by Software Update keeps its old commit.
- A pull is noticed by the commit: GitHub is asked at once for any number of files off, within the same ceiling.

## Does an alert already sent take itself back?
- Its row on the System Status chip reads "Still open" or "Resolved" by the check's last answer (`pg_ops_alert_integrity_fact()`); the mail and the bell row stay as sent.

## What was looked at and is not a cause?
- The packages equal their tags file for file (four betas of Dec 2026 compared, line ends included). `.htaccess`, `.user.ini` and `error_log` are not compared, files nobody lists are not reported, and the comparison is by content: file times and OPcache do not matter.
- An ordinary Software Update from 24 to 27 Dec, watched twice a second before, during and after: no alert.

## Why is only the software's folder asked for?
- The whole repository's recursive tree was 6.8 MB on 27 Dec 2026 and GitHub cuts at 7 MB; a cut tree is no reference. The `pinegrap/` folder alone is 2.2 MB.

Tests: `tests/integrity_false_alarm_test.php` runs the check itself in a folder of its own.
The Site keeper's step bound to this alert waits until the files are at rest: `docs/memory/workspace/site-keeper-emergency.md`
Related: `file-integrity-github-reference.md`, `docs/memory/platform/integrity-beta-build-update.md`
