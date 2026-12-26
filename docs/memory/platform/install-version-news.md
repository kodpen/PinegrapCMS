---
name: install-version-news
description: The upgrade screen's "Added since" list says each version in the reader's language, and its times stand in the person's own time zone, before the database is upgraded
module: install_version_news
---

## Where does the text of "Added since …" come from?
- `pg_install_version_news()` (`includes/fn/install_version_news.php`): one translated sentence for each version that has a `[NEW]` line in `changelog.txt`; every other version says "Miscellaneous bug fixes and improvements."
- Never from `changelog.txt`: that file is English only. Until issue #21224 the list printed its first `[NEW]` line cut at 120 characters, so a Turkish upgrade screen listed English lines.
- A heading of several versions (`2026.1.21 / 2026.1.22`) is kept under its first one.
- The sentence sums the version up. It is not extended with every `[NEW]` line of the open version.
- The language is the site's (`config.software_language`, `?local=` before it); a person has no panel language of their own.

## Whose time zone do the installer's times use?
- `pg_install_short_time_text()` (`core.php`) asks `pg_install_zone()`: the person's `user.timezone`, else `config.timezone`, else the server's. Before, it was always the server's, because the installer runs without `init.php`.
- The person is the one signed in to the panel or the administrator who unlocked the screen, by user name or e-mail (`get_install_log_username()`).
- It reaches "Last run", the backup line, the roll-back offers, an unfinished restore and "Another upgrade has been running since …" (now with its day).
- The screen runs before the upgrade, so each column is asked in a query of its own that may fail (`pg_install_quiet_value()`): `db()` would end the request. Tried on a sandbox with `user.timezone` missing, then both columns missing: the site's zone, then the server's.

## Why did the screen scroll sideways on a phone?
- "Install version … and replace existing site" (`#pg_install_mode_card`) kept to one line: 66 px too wide at 390 px in German, 21 in French, 11 in Spanish. It wraps now.

Related: docs/memory/platform/install-other-states.md, docs/memory/release/upgrade-changelog-rules.md
