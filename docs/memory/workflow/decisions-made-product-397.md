---
name: decisions-made-product-397
description: Decisions made, product part 397 (2026-12-26, owner polls 556, 557, 559): the words of Other in an anonymous poll, Pay With Iyzico on the shipped layouts, the widget files leave the general load
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-396.md`.

## What becomes of the words typed into "Other" of an anonymous poll? (owner, 2026-12-26, agent channel poll 556)
- Asked because an anonymous poll kept who typed which words. The owner chose "Adsız gösterilsin": the words are shown without names, in a shuffled order, and a sentence under the field says so before a person types.
- Not chosen: no "Other" row in an anonymous poll; the words hidden and emptied.
- Architect: words typed before the change are emptied once at the update, as their writers were told nothing; the API gives the texts as a list without voters. At closing or taking back, an anonymous poll's voter is replaced by a number that is no person's, in a shuffled order, with the time cleared; a closed anonymous poll is not opened again; an agent's question is never anonymous.

## Where is Pay With Iyzico offered? (owner, 2026-12-26, agent channel poll 557, answered in his own words)
- Asked from a classic order preview that refused a shop whose only method was Pay With Iyzico. His answer: "aslında kurulu sitelerde geçişi istememiştim. onun dışında şablon tasarımları ve english_default ve turkish_default a girebilir. kastettiğim şey eski sitelerdeki custom layoutlara sokmak için fonksiyon yığmamaktı".
- So: the method is offered on the system layouts, in the starter's files (english_default, turkish_default) and in the design templates. Nothing pushes it into a site's own custom layout, and no installed layout is migrated for it.
- It narrows the line of 2026-10-26 (#1743) in `decisions-made-product.md`, which kept the method off every old checkout and order screen.
- Architect: the Orders filter and the order report list the method; a page that shows a pay button with no method it can use is a fault and is mended.

## When do the widget files leave the general load? (owner, 2026-12-26, agent channel poll 559)
- Asked with the figures measured while the load was cut by entry point: without the widget files a visitor's page with no widget reads about 12.7 MB less and a panel screen about 10.2 MB less (a finding, measured again by the first step). The owner chose "Şimdi, yayından önce". Not chosen: first thing after the release, which the architect had recommended; never.
- It held the release and landed by 2026-12-28 (#22423 the last step); the release waits for one beta that carries these steps. No memory ceiling was raised. Where it stands: `core/widget-files-load.md`.
- Architect, for every file that leaves the general load: where a path is chosen by whether a function is there, the missing function means refusal, never the weaker path; a test runs the paths that decide rights with no file loaded.

Related: docs/memory/workflow/decisions-made-product.md, docs/memory/commerce/payment-method-lists.md
