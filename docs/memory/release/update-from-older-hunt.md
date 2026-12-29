---
name: update-from-older-hunt
description: Bug hunt (2026-12-28) of the update from 2026.3.1 and 2026.4.6, cut, doubled and on a full disk, and the first day after it: fixed, clean, left
module: update
---

## What was wrong?
- The steps run again, or an update cut before 2026.4.8, counted old article views again (`visitors/article-view-backfill-once.md`).
- The steps run again from before 2026.3.8 emptied the visitor statistics (`rerun-steps-that-empty.md`).
- The old dashboard's note was removed before anybody could copy it (`platform/upgrade-dashboard-note-shown.md`).

## Which updates end well?
- Filled sites, 19 and 5 versions: the schema of a new site, no row lost beyond what a step says it removes.
- SIGKILL about 19 times over the run, the browser closed half way, two administrators pressing Start: same schema, same data.
- The database server's disk full (3, 8 and 14 MB free, MariaDB 10.11): the version stops, the site's version stays at the last whole one, and Start goes on once there is room; nothing lost (what the screen says: `platform/disk-full-restore-trial.md`).
- MySQL 8.0.46 and 8.4.10 in their default strict mode: 2026.3.1, 2026.4.6 and 2026.4.10 filled, updated whole and killed up to 15 times: a new site's schema and the same data every time. Run again from 2026.4.10, 2026.4.6, 2026.3.7 and 2026.1: nothing changes.
- A style, common region, theme file and layout edited by the owner, and an edited "Online Store" design template of 2026.4.6: kept, every page answers.
- Visitors' German on a 2026.4.6 site (274 translations, `/de/` pages): every translated text still shown.

## The first day after it?
- About 2,000 addresses read as visitor, member and manager before and after: only wording, price form, cookie notice and the retired Twitter feeds differ. An unfinished submitted form is no longer public.
- Manager: 386 and 399 panel screens open. Member: signs in with the old password, saves the profile, changes the password, signs out.
- ERP-only user: books of 2026.4.6 (16 invoices, receipts, a cancelled one, expenses) read the same to the cent on the ERP screens, and a new account is saved. Uninvoiced orders in the profit report now have refunds taken off.
- Turn ERP on in the old site first: with it off every ERP screen answers 200 with an error page, so a status check alone says nothing.

## What is left?
- Before the steps run, a 2026.3.1 site shows a visitor a database error on `/shop-sidebar`; only the previous release's schema is promised in that gap.
- Not tried: a release before 2026.3.1, a panel in German on an older site (2026.4.6 has only English and Turkish).

Related: docs/memory/release/upgrade-runner-hunt.md, docs/memory/release/updated-site-shape.md
