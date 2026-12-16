---
name: cryptography-strengthening-sealed
description: Plan cryptography-strengthening, steps CS6-CS8, written from census CS3: every value sealed at rest moves to the authenticated form (AES-256-GCM) the gateway secrets already have
---

## What is it for?
- The census (`core/sealed-values-census.md`, `sealed-values-places.md`): four forms seal with AES-256-CBC and no MAC (`iv`, `connect`, `card`, `ical`); one, `gateway`, already writes AES-256-GCM as `pgenc2:` and still reads its older form.
- Without a MAC a value sealed with another key opens as bytes about once in 256 tries, and a changed stored value is not noticed. The cipher is not what a quantum computer breaks; the missing check is the fault.

## What is decided? (architect, 2026-12-16)
- One form for all: the `gateway` form as it is built, `pgenc2:` + base64 of a 12-byte IV, a 16-byte tag and the cipher. Its seal and open move into one pair of functions every form calls; `pg_gateway_secret_seal()` and `_open()` call the pair.
- Writers write the new form from the step on. Readers tell by the prefix: `pgenc2:` is opened with its tag, anything else by today's reader of that place. A failed tag is the opener's own failure value ('' , null or an empty array), never bytes.
- Nothing is rewritten when a site upgrades. Reset Encryption Key seals in the new form; CS8 moves what nobody saves again.
- No table and no column. The new form can be up to some twenty characters longer than the old one: a test reads every column `sealed-values-places.md` names from the install fixture and fails when one could cut its longest value. A column too narrow stops the step and is asked, never widened by the step.
- The Google sign-in secret's own IV column is left empty by a new write, not dropped.

## Steps (claim as `[plan:cryptography-strengthening] CS<n> — <topic>`)
The plan's holder marks lines `free`; a line without the word waits.

- CS6 (M) `free` The pair, and the forms `iv`, `connect` and `ical`: `encrypt_string_with_iv()`, `pg_connect_seal()`, `ws_personal_ical_seal_with()` and their openers; `pg_reseal_value()` writes the new form. Tests red first: a new value opens, an old value still opens, a wrong key and a changed byte fail, each opener's failure value; `tests/sealed_values_census_test.php` holds.

- CS7 (S) `free` after CS6: the form `card`: `encrypt_credit_card_number()` writes the new form; `pgc1:` and the mcrypt reader stay as readers. Every screen that opens a card number (`sealed-values-places.md`) reads both.

- CS8 (S) `free` after CS7: the site's daily run seals again, through `pg_reseal_registry()` with the key unchanged, at most a few hundred values a run until none of its places holds an old form; a value that does not open is left as it is. Where it stopped is a `config_text` row. No screen.

## What must not be skipped?
- Search first: every caller of the sealing and opening functions the census names; a reader that checked a value by its shape keeps that check.
- The copies the reset run does not reach (the census's list) stay readable by the old reader; none gets a rewrite of its own.
- `core/sealed-values-census.md` and `core/security-helpers-and-secret-storage.md` are corrected by each step for what it changed.

Related: docs/memory/plans/cryptography-strengthening.md, docs/memory/core/sealed-values-census.md
