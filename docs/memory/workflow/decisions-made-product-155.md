---
name: decisions-made-product-155
description: Decisions made, product part 155 (2026-12-04), the site problem report's consent: one config column approved, the identity choice opens on anonymous, the question is asked on every site
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-154.md`.

## Is the site problem report's column approved? (owner, 2026-12-04, agent channel poll 7, message 303)
- Asked: one column added to `config` that holds whether the site sends the report and as whom: 0 off (the default), 1 anonymous, 2 with the Hostname; an addition only, every upgraded site starts with the report off.
- His answer: "A: Onaylıyorum". Not chosen: "B: Şemayı önce konuşalım".
- Decided: the column is added by step SR3 of `plans/site-problem-report-steps.md` as a step of 2026.11.0. A table or column the plan does not name is asked anew (CLAUDE.md, Fixed rules 5).

## Which identity is chosen when a site switches the report on? (owner, 2026-12-04, agent channel poll 8, message 304)
- Asked: the two choices he set on 2026-12-02, anonymous or with the Hostname; which one the form opens on.
- His answer: "A: Anonim seçili gelsin". Not chosen: "B: Alan adıyla seçili gelsin".
- Decided: the choice opens on anonymous; the site's owner may add the Hostname. An anonymous report carries a random installation id, no Hostname and no licence key.

## On which sites is the report's question asked? (owner, 2026-12-04, agent channel poll 9, message 305)
- Asked: the setting is on every site and starts off; whether the question, where the Update channel is set, is asked on every site or only on those of the beta channel.
- His answer: "A: Her sitede sorulsun". Not chosen: "B: Yalnız beta kanalındaki sitelerde".
- Decided: the question is asked on every site, the stable channel's too; the report stays off until the site's owner says yes. Hosted and demo mode keep it off, as the plan binds.
- Still his: who opens the `bug` issue from a report and how long the vendor keeps one; asked before SR5 and SR2 are given out.

Related: docs/memory/workflow/decisions-made-product-154.md, docs/memory/plans/site-problem-report.md, docs/memory/plans/site-problem-report-steps.md
