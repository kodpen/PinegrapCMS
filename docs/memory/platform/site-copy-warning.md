---
name: site-copy-warning
description: A backup restored at another address - the warning on the installer's result and in General settings that lists what the copy still sends, and the remote backup copy that waits there.
module: site_copy
---

## When does the warning show?

- The installer restored a backup at another address than the one it was taken at: `config_text` `site_copy_from` keeps the old address. It is written once the versions have run, because an older backup has no `config_text` table before that.
- A new Hostname saved in General settings starts no warning: there an administrator moves the site.
- Site Settings > General shows it until "Got it" is pressed, and only while the site is at another address than the one on record.
- It changes nothing: no sender is switched off or held.

## And at the same address on another server?
- Architect (2026-12-28): a sentence, nothing held back, as for a copy at another address. Shown on the restore's last screen, in the bell (`old_server`) and in General settings until "Got it".
- Known by a server without a key of its own (`new_server`) at the backup's address; `config_text` `site_copy_same`, written by the owed step `old_server`. The latest restore's warning replaces an earlier one that came with the backup.
- The list is the same, plus what waits at another address but not here (`pg_site_copy_shared_facts()`): remote backup copies, file storage, people's calendars; and the assistants that flows started at a time ask, as each server pays for its own run (`pg_site_copy_assistants()`; a flow an event starts runs where the event came).

## What is on the list?
- What charges a card comes first.

- `pg_site_copy_list()` (`includes/fn/site_copy.php`) is pure and takes the facts `pg_site_copy_facts()` reads: work that is on and whose stored secret this copy can open, each with the link to the screen that switches it off.
- With a new `ENCRYPTION_KEY` that leaves the server's own mail, push, webhooks, search engines, IndexNow and a Fediverse account with followers; the table is in `platform/test-copy-what-goes-out.md`.
- A new sender adds its fact and its row there.
- Campaigns that may be sent twice have their own warning, for every restored backup: `restore-campaigns-sent-again.md`.
- E-documents are not listed (nothing sends them by itself), and neither are the file storage, the calendars and the remote backup copy, which wait (`pg_outside_waits()`).

## Which backup copies wait?

- The weekly archive's name does not tell which site it is of. A copy that sends to the same place would replace the live site's archive and delete by its own number of weeks.
- So the automatic backup sends and deletes nothing outside while `pg_outside_waits()` is true (`pg_backup_remote_shared()`): S3, FTP, and a cloud account with a folder name typed in. A cloud account without one uses a folder named after the Hostname and goes on.
- The backup on the server is made and thinned out as always. The Site Log and the Backups card say that the remote copy waits; it is not a failure and raises no alert; a failure the live site had on record is cleared.
- "The site moved here" under Site address lets it go on.

## What does the installer do for a backup without a record of its address?

- It calls `pg_outside_moved()` with the address of the backup before the versions run, and again after them in the owed step `old_address` (`includes/fn/install_owed.php`), which also writes `site_copy_from`. The old address is in the state as `owed['moved']`, as the versions may finish in another request; the result reads it there too.
- With one server and one `config.php` the key stays, so the list is the long one; a new `config.php` gets a new key and the short one.

Tests: `tests/site_copy_test.php`, `tests/site_outside_test.php`, `tests/backup_remote_waits_test.php`.
