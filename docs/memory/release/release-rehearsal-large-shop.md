---
name: release-rehearsal-large-shop
description: Update from 2026.3.1 to 2026.11.0 with 200,503 orders and 601,251 order lines (2026-12-29): seconds and disk of each step, free space on a shared disk, the cut update mended by FTP
---

## Which shop was updated, and did it pass?
- 2026.3.1 with every kind of record, and the rows of `release-rehearsal-large-shop-script.md`; package of 13c7d9376f, MariaDB 10.11 (buffer pool 128 MB), 4 cores, PHP 8.3. Before: `orders` 97 MB, `order_items` 89 MB, both MyISAM.
- Passed: files whole, database about 80 seconds, schema as a new install but for the engine of `order_items`, no order or line changed.
- `order_items` stays MyISAM by design: over 250,000 rows it is left for the Database Engine screen, and each later column copies it.

## How long do the steps on the two tables take, and how much disk?
- `orders`: to InnoDB 2.7 s and 359 MB; the address lines to 255 characters 3.2 s and 392 MB; three columns and two indexes before the engine changes about 2.4 s and up to 95 MB each; every later index under 1 s and 8 MB.
- `order_items`: ten columns and an index, about 3.2 s and 79 to 90 MB each, 36 s together.
- The whole database: 531 MB at one moment, 163 MB kept.
- Step 11.0.460 of #23558 (its branch, before it landed): the three sums to bigint 3.6 s and 419 MB, `piece_places` 3.8 s and 90 MB. The peak is the same kind: 578 MB.

## Is 350 MB of free space enough?
- For the files: yes, 309 MB at most. For a site whose database is on another disk too.
- Not for this shop with site and database on ONE disk: the upgrade stands at 58 % in 2026.4.4, 0 MB free, without a word about the disk (watched 150 s). Room made and `install/` opened again, it ends with nothing lost.
- 350 MB plus three times `orders` (641 MB): ends by itself in 160 s, but the disk fills for a moment and `orders` stays MyISAM ("left on MyISAM (failed)" in the PHP log). With 900 MB `orders` moves too; most used 837 MB.
- The "Free space" line of the upgrade page is read after the files have taken their room.

## Does the way out of a cut update work, word by word?
- Yes, tried with this shop: Update with 200 MB free left 500 at every address, `install/` too. Room made, `config.php` saved, the update zip's files copied over by FTP, `install/`, sign-in, upgrade: all 6,864 files right, `config.php` untouched, schema and data as in the uncut run.

## What was looked at on the updated site?
- A guest's cart and checkout up to the receipt (offline payment); 673 panel addresses as administrator: 500 only from five old files of the Cleanup tool's list; View Orders in 1.6 s; every job twice.
- `config.version` set back and the upgrade run again: 8 seconds, no table rebuilt, schema the same, no order or line changed. Counters, the performance log and the SEO check marks start afresh.
- One `api.php` request that runs while the files are replaced ends in a 500 (`pg_page_noindex_ready()` undefined: old code meets a new file). The update goes on.
- A panel check must first prove it is signed in: a lost session answers 200 with the sign-in page everywhere.

## What was not tried?
- MySQL 5.7 and 8 with this shop, 2026.4.10 with it, a real slow host, a hosting account's own FTP, a card payment.

Related: docs/memory/release/release-rehearsal.md, docs/memory/release/update-cut-old-updater.md, docs/memory/release/release-notes-lines-update.md
