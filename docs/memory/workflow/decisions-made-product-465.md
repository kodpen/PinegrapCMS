---
name: decisions-made-product-465
description: Decisions made, product part 465 (2026-12-29, owner): the "Powered by Google Translate" line is drawn, off at first on running sites, on for new ones
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-464.md`.

## Is the "Powered by Google Translate" line drawn, and where does its switch start?
- Owner (2026-12-29): it is drawn. On a running site the switch starts off, on a new site it is on. The switch of Settings › Languages had been saved and drew nothing (#23513).
- Background, not the owner's words: Google's terms ask for the line, and running sites carried the switch on by default without ever choosing it.
- So an update turns the switch off once and never touches what the administrator chose after it. How it works: `core/content-translation-attribution.md`.
