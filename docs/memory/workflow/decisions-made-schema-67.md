---
name: decisions-made-schema-67
description: Decisions list, schema part 67 (2026-12-10): table ws_digest keeps the daily digest's setting (who writes it, hour, channel, what it covers), as config has no room for a column
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-66.md`.

## Where is the daily digest's setting kept? (owner, 2026-12-10, channel message 1425)
- In a new table, made in a 2026.11.0 migration step with `install_create_table()`: `ws_digest`, one row: whether it is on, who writes it (Claude or Pinegrap AI), the hour, the channel, what it covers, and the person who switched it on. He chose "Yeni küçük tablo".
- Asked by step DD1 of `plans/assistant-daily-digest.md`: the digest gains a writer and a choice of topics, and `config` has no room for another column (`workspace/workspace-claude-daily-summary.md`: 1 byte left under the limit `tests/innodb_test.php` keeps).
- Not chosen: no schema, Claude's two settings (`config.ws_claude_summary_hour` and the channel) reused, Pinegrap AI writing whenever Claude is not connected; then nobody chooses the writer or the topics.
- Why a table and not a wider key: a digest per person, if it is asked for later, is more rows of the same table.
- The two `config` columns stay: DD1 copies their values into the row and reads the row from then on. Dropping them is not part of this decision.
- Column names and types are the step's own call.
