---
name: decisions-made-product-229
description: Decisions made, product part 229 (2026-12-13): the maintenance scan lists only what a check found wrong, a tool with nothing wrong is never a problem; its screen is built from the panel's real parts
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-228.md`.

## What may the maintenance scan call a problem? (owner, 2026-12-13, in the architect's window)
- How it came up: the architect's first picture of the Problems list showed eight problems, four of them tools: "Caches: cleared", "Server rules: rewritten", "Write permissions", "Retired release files", ticked for one click.
- His words: "önbellek ve sunucu kuıralları nasıl 8 sorundan birisi olabilir" and "bunlarda sorun yokken bile sorun diyor aptal bir sistem gibi".
- Decided: a line is a problem only when a check found something wrong at that scan. A tool with nothing wrong is never listed and never counted; with nothing wrong the list is empty and says so.
- Clearing caches, the table scan, Storage and the notification switch are tools: they stay as buttons in the section's Tools row.
- Server rules, write permissions, the CA bundle and Clean Up reach the list only through their check: rules that are missing, a folder that refuses a write, a missing bundle, a retired release file on the disk.
- The rule: `ui/settings-maintenance-scan-problem-rule.md`.

## Which fixes come ticked? (architect's reading, 2026-12-13, replacing the reading in part 228)
- Ticked: a fix that can be run again and loses nothing (server rules repair, write permissions repair, CA bundle update, table repair).
- Unticked: a fix that moves or deletes a file or changes a record a person made (Quarantine, Ignore, "Turn it off", Clean Up's delete).
- No tick box: what a person decides elsewhere.
- The owner's own words bind above this reading: nothing unticked is fixed (`decisions-made-product-228.md`).

## How is the section's screen drawn? (owner, 2026-12-13, agent channel, under message 2150)
- His words, of a hand-drawn sketch of the screen: "bu çizim uygun değil. gerçek arayüz öğelerinden modernize şekilde tasarım çıkart. design_examples incele".
- Decided: the screen is put together from parts that exist, the Design examples pattern "Settings pane" and the markup of the Security Scan and Tools cards, in the panel's own style. The pictures sent to him: agent channel messages 2155 and 2156.
- A sketch that draws panel parts by hand is not shown to him again (`screen-described-in-plan.md` already says where a screen's parts come from).

## Does the plan's PR wait for his yes? (owner, 2026-12-13, in the architect's window)
- His words: "çizimleri onaylamadan pr falan açma".
- Decided for this plan: its PR stayed a draft until he had said yes to the pictures. His yes, the same day, of messages 2155 and 2156: "Onaylıyorum".

## What does this mean for a bug hunt or an audit?
- A maintenance scan that lists a tool, or counts a line while nothing is wrong, is a fault, not a look question: a `bug` issue.

Related: docs/memory/workflow/decisions-made-product-228.md, docs/memory/ui/settings-maintenance-scan-problem-rule.md, docs/memory/workflow/screen-described-in-plan.md
