---
name: upgrade-dashboard-note-shown
description: The upgrade screen shows the administrators' note of the old dashboard, which 2026.4.2 removes, as text to copy
module: install_language
---

## Why does the upgrade screen show a note?
- 2026.4.2 drops `dashboard.notes_widget_data` and its line asks to copy the note first. While the upgrade waits every panel screen leads to the installer, so the note could be read nowhere and was lost.
- "Your dashboard notes" stands under the checks, read-only, only to somebody who opened the installer's lock (an administrator), and only while the column exists.

## What does it leave out?
- An empty note and the sample every site began with (its SHA-1 in `pg_install_dashboard_note()`). Tags become lines and dashes.
- `php install/index.php automated_upgrade` shows nothing: nobody reads it.

Tests: `tests/install_language_test.php`.

Related: docs/memory/platform/install-version-news.md
