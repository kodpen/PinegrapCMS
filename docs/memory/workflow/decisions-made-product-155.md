---
name: decisions-made-product-155
description: Decisions made, product part 155 (2026-12-04), the site problem report's consent: a config column approved, not used, the identity choice opens on anonymous, the question is asked on every site
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-154.md`.

## Is the site problem report's column approved? (owner, 2026-12-04, agent channel poll 7, message 303)
- Asked: one column added to `config` that holds whether the site sends the report and as whom: 0 off (the default), 1 anonymous, 2 with the Hostname; an addition only, every upgraded site starts with the report off.
- His answer: "A: Onaylıyorum". Not chosen: "B: Şemayı önce konuşalım".
- The leave is not used. Architect (2026-12-13, on PR #15304): the choice is kept in the `config_text` row `problem_report`, same values, and no column is added. `config` takes no new column since 11.0.145: one more, a TINYINT included, breaks the room `tests/innodb_test.php` keeps for upgrades (`data/config-table-no-varchar.md`).
- The approval was a leave to change the schema, not a behaviour: the site's owner sees no difference. A table or column the plan does not name is asked anew (CLAUDE.md, Fixed rules 5).

## Which identity is chosen when a site switches the report on? (owner, 2026-12-04, agent channel poll 8, message 304)
- Asked: the two choices he set on 2026-12-02, anonymous or with the Hostname; which one the form opens on.
- His answer: "A: Anonim seçili gelsin". Not chosen: "B: Alan adıyla seçili gelsin".
- Decided: the choice opens on anonymous; the site's owner may add the Hostname. An anonymous report carries a random installation id, no Hostname and no licence key.

## On which sites is the report's question asked? (owner, 2026-12-04, agent channel poll 9, message 305)
- Asked: the setting is on every site and starts off; whether the question, where the Update channel is set, is asked on every site or only on those of the beta channel.
- His answer: "A: Her sitede sorulsun". Not chosen: "B: Yalnız beta kanalındaki sitelerde".
- Decided: the question is asked on every site, the stable channel's too; the report stays off until the site's owner says yes. Hosted and demo mode keep it off, as the plan binds.
- How long a report is kept and who opens the `bug` issue were answered on 2026-12-13: `decisions-made-product-221.md`.

Related: docs/memory/workflow/decisions-made-product-154.md, docs/memory/plans/site-problem-report.md, docs/memory/plans/site-problem-report-steps.md
