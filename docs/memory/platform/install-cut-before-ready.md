---
name: install-cut-before-ready
description: A new installation cut between its tables being put in place and the versions (phase swapped): the window that started it goes on, everybody else reads how to start again (#21051)
module: install_cut_run
---

## Who goes on with it?
- The window that started the run: its id posted and in the session, into the same database, within an hour (`pg_install_cut_continues()`, the rule of `pg_restore_upgrade_continues()`). Phase `swapped`, and `loaded` when the rename went through in the database and PHP was killed before it was recorded.
- Only a new installation (the state's folder is the baseline or a starter site). A restored backup in the same phase and an update keep their lock.
- An empty `user` table never opens anything: it only changes what the lock screen says.
- With an empty `data/config.php` there is no lock, and the form's own database settings are the proof; the same window goes on without the "verify reinstallation" question, any other one is asked it.

## What does somebody without that window see?
- No administrator yet: "The installation of this site was cut off", no fields (`pg_install_ui_cut_unowned()`): empty the database, or delete the content of `data/config.php` on the server, and start again with the database's user name and password. The installer had no other proof of the site's owner, and none was added.
- Administrator already added: the usual lock; after sign-in a warning, for a day, that the installation was cut and is to be done again (`pg_install_ui_cut_unready()`).

## What does the request that goes on do again?
- Everything between the swap and the versions; each part can run twice. The administrator the cut request added is taken as the installer's own (new dashboard, "Set up your site"), not as a user of a backup.
- Words and region are one transaction: before, a cut between two statements left states without shipping methods, and the region refuses a second run.
- Tables of an earlier site that the cut request did not get to drop go first (`pg_install_cut_drop_leftovers()`).

## Why?
- The lock closes as soon as `config`, `page` and `user` exist, seconds before an administrator does: the window was turned away and the lock asked for somebody who did not exist. The only way on was emptying the database by hand.
- Test: `tests/install_cut_run_test.php`.

Related: docs/memory/platform/install-run-cut-request.md, docs/memory/platform/install-owed-steps.md
