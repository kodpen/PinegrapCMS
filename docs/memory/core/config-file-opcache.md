---
name: config-file-opcache
description: Why every write of data/config.php asks OPcache to forget the file (pg_opcache_forget()), what a save lost without it, which screens write config.php (#12696)
module: core
---

## What does a write of config.php do after the file is replaced?
- `pg_write_config_file()` (`includes/fn/core.php`) calls `pg_opcache_forget(CONFIG_FILE_PATH)` after a successful rename or in-place write. The installer's own `fopen` write of the file calls it too (`install/index.php`).
- `pg_opcache_forget()` calls `opcache_invalidate($path, true)` when the function exists, silenced (a host may disable it or limit it with `opcache.restrict_api`). A second argument replaces the call (a callable) or puts it back (false): the tests' hook.

## What went wrong without it?
- Reported on dev (PHP 8.5, `opcache.revalidate_freq` 2), issue #12696: E-mail sending's sheet said "Site Settings saved." while the card still read "Goes with PHP mail() on this server". The request after the redirect included the cached `config.php` of before the write, for up to `revalidate_freq` seconds (60 on many hosts, never with `validate_timestamps` off).
- Worse than a stale screen: the pane drawn from the old constants posts every field of its cards, so a save pressed in that window (the page's Save, a mailbox's Finish, another sheet) wrote the old values back.
- No screen draws in the request that wrote the file: the page redirects, the dialog reads the pane in a new request, and E-mail sending's test e-mail is sent from that next request.

## Which screens write config.php?
- All through `pg_write_config_file()`, so all are covered: E-mail sending (`pg_mail_settings_save()`), the Private Label card (`appearance.save.php`), the page cache's lifetime (`features.save.php`, `PAGE_CACHE_TTL`), the encryption key reset (`security.save.php`).

Tests: `tests/config_file_test.php` (`test_config_file_write_asks_opcache_to_forget_the_file`).

Related: docs/memory/core/init-constants-and-config-file.md, docs/memory/core/lang-compiled-cache.md
