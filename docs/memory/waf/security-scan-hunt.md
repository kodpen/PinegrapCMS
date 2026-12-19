---
name: security-scan-hunt
description: Security Scan bug hunt (2026-12-17) - what was fixed in the file walk and the finding actions, what read clean, what is left
module: security_scan_files, security_scan_section
---

## What was fixed?
- The file walk's state row was written with a bare `json_encode()`; a cursor or settings-file place that was not valid UTF-8 made it `false`, `pg_config_text_save()` got '' and deleted the row: the baseline was lost and every run started the walk over. Now `pg_security_files_state_encode()` (cursor kept as `cursor_hex`).
- Such a place, or one over the 500-character `place` column, made the finding's insert fail without a word. Findings, the baseline and the unread list now use `pg_security_place_storable()`: odd bytes as `%XX`, a long place cut to 450 characters plus `…#<sha1>`. The rules still judge the disk's name; Quarantine of such a place finds no file and refuses.
- `security_scan_act` (Quarantine, Restore, Ignore, Reopen, Turn it off) took a GET with the token; it is POST only now, as `maintenance_scan_fix`.

## What read clean?
- Cursor order (`pg_security_place_compare()` agrees with `sort(SORT_STRING)`), skipping of done folders, symbolic links never followed, quarantine and backup folders skipped.
- Pass restart on a reference key change and the clearing of listed files (`security-scan-build-reference.md`); closing unseen rows only after a full pass and never under an unread folder.
- `security_scan_job.php` only requires `maintenance_scan_job.php`, whose claim and lock cover it; one run at a time by `GET_LOCK('pg_security_scan_<md5 of DATABASE()>')`.
- Staff gate (role 2 and above) and token on `security_scan_step` and `security_scan_act`; the content pass's cursor and close; the accounts and settings texts all go through `lang()`.

## What is left?
- An upload folder set to a place inside the software folder other than `data/files` or `data/layouts` is walked twice, once as software files.
- The state row is bounded by `config_text`'s 65,535 bytes; a site with several hundred `.htaccess` files would stop saving it. Not met on any known site.
- Not opened on a sandbox: no screen drawing changed.
