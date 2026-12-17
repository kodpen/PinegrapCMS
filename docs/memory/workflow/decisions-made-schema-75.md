---
name: decisions-made-schema-75
description: Decisions list, schema part 75 (2026-12-17): five site access columns on ws_wtables and the table ws_wtable_site_people for a Data table's site access, as the owner allowed them
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-74.md`.

## May a Data table's site access get five columns and a table? (owner, 2026-12-17, poll of agent channel message 3120)
- Asked for plan `data-on-site`: "veri tablosu kaydına beş sütun ve adla seçilen kişiler için bir tablo açılsın mı?". Offered: five columns and a table; five columns only, the named people inside the rules' text. Owner: "Evet: beş sütun ve bir tablo".
- On `ws_wtables`: `site_view`, `site_add`, `site_update`, `site_delete`, each `TINYINT UNSIGNED NOT NULL DEFAULT 0` (0 nobody, 1 named people, 2 every signed-in member, 3 everyone), and `site_rules MEDIUMTEXT NULL` (JSON read in PHP: the columns the site reads and writes, fixed values, checks, limits).
- Table `ws_wtable_site_people`: `table_id INT UNSIGNED NOT NULL`, `action TINYINT UNSIGNED NOT NULL` (1 view, 2 add, 3 update, 4 delete), `user_id INT UNSIGNED NOT NULL`; `PRIMARY KEY (table_id, action, user_id)`, `KEY idx_user (user_id)`; InnoDB, the site's character set.
- One sub-step of the open version with the `install_*` helpers; the table listed in `get_tables()` and the baseline. Every table starts closed (all four 0, rules NULL); no data is moved.
- A removed user's rows of `ws_wtable_site_people` are deleted with them; a table moved to the bin keeps its rows, a table deleted for good loses them.
- No schema for the rest of the plan: the row's owner is the existing `ws_wtable_rows.created_by`; the widget, the token and the limits store nothing new.
- The `[SCHEME]` item: "Site access columns on ws_wtables and the ws_wtable_site_people table".

Related: docs/memory/workflow/decisions-made.md, docs/memory/workspace/data-site-overview.md, docs/memory/workspace/data-site-access.md
