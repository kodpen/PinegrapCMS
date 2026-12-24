---
name: sealed-values-daily-reseal
description: The general job's daily re-seal: values still in an older sealed form are sealed again in the authenticated form with the key unchanged, a few hundred a day, its place in config_text reseal_daily
---

## What does it do?
- `pg_reseal_daily()` (`includes/fn/reseal.php`), the general job's part `reseal_daily`: once a day, with the site's key unchanged, every `pg_reseal_registry()` place whose value is not yet `pgenc2:` is opened and sealed again in the authenticated form (`sealed-authenticated-form.md`). No screen and no log line.
- At most `PG_RESEAL_DAILY_LIMIT` (300) rows a run. Entries in registry order, rows by their key; a JSON column with sealed values inside (`fields`) is read whole, the rest only where the column is `NOT LIKE 'pgenc2:%'` (`pg_reseal_daily_entry()`).
- A value that does not open is left as it is. A write goes back only where the column still holds the value read (`pg_reseal_row()`), so a save or a Reset Encryption Key in between wins.

- Before its own share it finishes a site's first key (`platform/site-key-at-the-update.md`).

## Where does it keep its place?
- `config_text` `reseal_daily`: JSON `entry` (registry index), `after` (last key read), `resealed` and `failed` in this pass, `day` (last run, Y-m-d, site time), `finished`. Not a schema change.
- A run first claims its day with `pg_config_text_claim()`, so of two overlapping ticks only one reads.
- A pass ends the run. A pass that sealed nothing again and had no failed write sets `finished`, and the run reads nothing after that. A failed write starts a new pass the next day. To run it again, delete the row.

## How does the same key change the re-seal?
- `pg_reseal_value()` with the old key equal to the new: a `pgenc2:` value is skipped (nothing to move to), and the `iv` kind's "already sealed with the new key" check is left out, as both opens are the same.
- A key over 32 characters skips the `card` entry, as the card cipher would stop the request.

Related: docs/memory/core/sealed-values-census.md, docs/memory/core/sealed-authenticated-form.md
