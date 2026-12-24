---
name: decisions-made-schema-90
description: Decisions made, schema part 90 (2026-12-23): the switch that holds known video players until the visitor answers is the config_text row cookie_consent_players, no column
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-89.md`.

## Where is the switch that holds video players kept? (owner, 2026-12-23, agent channel poll 397, message 6242; place: architect)
- Why asked: the behaviour the owner chose in `decisions-made-product-319.md` is a setting of the cookie notice, whose other settings are columns of `config`.
- Owner (2026-12-23): "Ayar eklensin, yeni sitelerde açık". It names the setting, not where it is kept.
- Architect: a row of `config_text` named `cookie_consent_players`, `1` for on, no row for off. No column and no schema step: `config` takes no new column (`data/config-table-no-varchar.md`).
- A new installation writes the row with its first day's steps; a running site has none, so nothing changes on it until its operator turns the switch on.
- Which services are known is code (`pg_consent_player_services()`), not data.

Related: docs/memory/workflow/decisions-made-product-319.md, docs/memory/platform/README.md
