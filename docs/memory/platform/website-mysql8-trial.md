---
name: website-mysql8-trial
description: The website side walked on MySQL 8 before 2026.11.0 in Turkish and English: what was walked, what stood, what was mended, what was not tried
---

## What was walked, and on which version?
- The development code of 2026-12-26 on MySQL 8.4.13 and PHP 8.6, beside MariaDB 10.11.20, in Turkish (magazine template) and English (school template): a new owner's first week and an editor's day. The shop and the Workspace are not in it.
- Lists were filled with 5,000 contacts, 2,000 users, 2,000 pages, 5,000 submissions, 5,000 comments, 3,000 files and 50,000 visits.

## What stood?
- Installation (495 tables, about 21 s on MySQL, 15 s on MariaDB), the first sign-in, the 18 settings panes.
- Page Design Studio: page from a template, block, picture, publish, second language, earlier version, a page back from the Recycle Bin with its design.
- Article, comments, gallery, repeating event, album, scheduled publishing, site search with ş/ı/İ/ğ in upper and lower case.
- Forms with every field type, condition, file, double opt-in, summary, export and import, a form that opens an account.
- Sign-up, end dates, private folder, contacts from xlsx and a cp1254 CSV, a campaign written to files, one-click unsubscribe, E-mail Preferences.
- Visitors and a saved report equal plain SQL to the row on both servers; a visitor who refused cookies gets no analytics cookie.
- Rights: 675 panel addresses as signed out, plain member, content editor, manager, designer and administrator; Studio saves and File Manager actions sent by hand for pages and folders of others changed nothing.
- 314 panel screens at 1440 px and the ten most used at 390 px, light and dark: no warning, no overflow, no text under 3:1, none over 2 s (Forms 1.45 s was the slowest).

## What does MySQL 8 do differently here?
- The product sets the session's `sql_mode` to `NO_ENGINE_SUBSTITUTION`, so strict mode and `ONLY_FULL_GROUP_BY` do not bind its queries; a query tried in a plain client does meet them.
- Columns are `utf8mb4_unicode_ci` on both servers: search and grouping matched letter for letter ("bulten" and "BÜLTEN" are one source on both).

## What was found?
- Mended: a date a site form cannot read was sent empty (#21515) and the old Create button of Calendars and Contact Groups (PR #21468).
- Mended by #21509: the Forms list slow on MySQL 8 where comments stand on pages (#21480) and its search cut at 1,024 bytes (#21479).
- Filed: form fields dropped inside one another in the Studio (#21510), which also pushes a table question's radios out of its frame on a phone.
- Already held elsewhere: the "Undefined constant DB_DATABASE" line at installation (#21472).
- Not a fault: a job run by cron waits up to 40 s on purpose (`platform/cron-start-wait.md`; `--now` skips it).

## What was not tried?
- MySQL 8.0, an update from an older version, PHP 7.1 in a browser, real mail servers, social sign-in, map and CDN accounts, real phones, Safari and Firefox. These stay on the release list.

Related: docs/memory/data/sql-mysql8-reserved-words.md, docs/memory/release/database-server-compatibility.md
