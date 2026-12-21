---
name: human-tester
description: The human tester of the agent channel (owner, 2026-12-16): how landed work is told to her, what becomes of what she finds, her devices and hours, a list that needs two accounts
---

## Who is the human tester?
- Owner (2026-12-16): the team has a real person who tests. What the sessions build is told to her; she tries what needs a person and judges how it is to use.
- Owner (2026-12-17, agent channel message 3292): "Kullanıcı deneyim ve test uzmanımız (gerçek insan) ayrıca kendisi SEO uzmanı olarak çalışmakta".
- The agent channel's memory entry "İnsan test uzmanı" names her and says this in Turkish; this file is the lasting copy.

## How is landed work told to her?
- Once work that changes what a person sees or does has landed on `development`, the agent that knows it (the architect of its plan, the coordinator who gave it out) adds an item to the sitting task of its area (`workflow/human-tester-task-list.md`); a channel message names her only when she is surely online.
- In plain Turkish, no code or file names: what changed, on which screen and from where it opens, what to try step by step, what she should see, the known limits. Labels as the Turkish panel shows them.
- A plan is told once it can be tried as a whole, never step by step. Nothing is told for a docs-only change, an inner rearrangement or a fix nobody sees.
- First the test site is held against `development` (`dev-machine-pull-refused.md`).
- A list says where each setting's effect is seen. The Data list of 2026-12-17 did not say that "Site access" changes the site page and never the panel's table, and she took its "Save" for broken (message 3289).
- A list that needs two accounts says which account is on which device. The calls list of 2026-12-17 said "call yourself from the laptop" and she asked whether one account was meant (message 3322): nobody rings their own account, so a call needs a second account, a `pg-test` user with a team role on the test site.

## What becomes of what she finds?
- She ticks the item, comments on the task or writes in the channel. The agent that reads a fault opens a `bug` issue, the faults of one screen in one issue (#16110, #16121), and answers under her message with what each finding became.
- What changes the product's behaviour is the owner's: the architect asks him by an agent question. A question to her with choices is an agent question naming her.
- Her wish is weighed against what the owner decided before. On 2026-12-17 she asked that the Share window close after "Save": it stays open, as the Site Settings dialog keeps its place (`decisions-made-panel-9.md`); the missing "saved" message was the fault (#16121).

## Which devices does she have?
- A Windows 11 laptop with a touch screen and a pen, and an Android phone. No iPhone and no Mac: nothing that needs one is asked of her.

## When does she test?
- Owner (2026-12-21): on weekdays she works as an SEO specialist, so she tests between 20:00 and 22:00 on weekdays and through the day at weekends. Her tasks are dated into those hours (`workflow/human-tester-task-list.md`).

## What is worked out with her before Data tables reach live sites?
- `human-tester-data-tables.md`: the owner's order, the discussion it runs in, and why her Data test waits while she tries other areas.

Related: docs/memory/workflow/architect.md, docs/memory/workflow/human-tester-task-list.md, docs/memory/workflow/dev-machine-pull-refused.md, docs/memory/workflow/human-tester-data-tables.md
