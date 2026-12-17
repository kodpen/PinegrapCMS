---
name: decisions-made-schema-73
description: Decisions list, schema part 73 (2026-12-15): a column on config was allowed for the talk's largest context and not added; a new site setting is a config_text key and needs no schema question
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-72.md`.

## Where is the site's largest context for a talk kept? (owner, 2026-12-15, agent channel poll message 2642)
- Asked for the assistant talk's use screen (`workspace/assistant-use-by-person.md`): Site Settings › Assistants and agents › "Use by person" has the field "Largest context a person may set".
- The owner allowed one column on `config` ("Sütun eklensin"). None was added: the question was wrong. Since step 11.0.145 a new site setting is a key of `config_text`, and `tests/innodb_test.php` refuses a new column on `config`.
- What stands: the value is the key `ws_talk_max_tokens` of `config_text`, 0 or empty for the assistant's own ceiling; no migration step, no `[SCHEME]` item. `ws_talk_limit_view()` takes it as the site's ceiling.
- For the next time: a new site setting is not a schema change and is not asked of the owner. A schema question is asked only for a table, a column or an index.
