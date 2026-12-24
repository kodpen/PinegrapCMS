---
name: decisions-made-schema-90
description: Decisions made, schema part 90 (2026-12-23): config gains cookie_consent_players, the switch that holds known video players until the visitor answers the cookie notice
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-89.md`.

## May the open version add a column for the switch that holds video players? (owner, 2026-12-23, agent channel poll 397, message 6242)
- Why asked: the behaviour the owner chose in `decisions-made-product-319.md` is a setting of the cookie notice, and that notice's settings are columns of `config`.
- Owner (2026-12-23): "Ayar eklensin, yeni sitelerde açık". His option named the setting, not the column; the architect told him the same day, in the session with him, that the setting is kept in this one column.
- Decided: `config.cookie_consent_players`, TINYINT NOT NULL DEFAULT 0, with `install_add_column()` in the open version's step and in `baseline.sql`. Rerun twice on a dev database.
- A new installation writes 1, in the one `INSERT INTO config` line of `baseline.sql`; a running site keeps 0, so nothing changes on it until its operator turns the switch on.
- No index, no other column: which services are known is code (the consent catalogue), not data.

Related: docs/memory/workflow/decisions-made-product-319.md, docs/memory/platform/README.md
