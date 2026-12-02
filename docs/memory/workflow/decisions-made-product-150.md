---
name: decisions-made-product-150
description: Decisions made, product part 150 (2026-12-02): the System Status gauge's bar is a flow of data under a slit, its pace by score and its colour in steps; red flares while a security check fails
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-149.md`.

## How does the bar of the System Status gauge move? (owner, 2026-12-02, said to the architect)
- Before: the bar's squares twinkled in place (`ui/system-status-gauge-layers.md`).
- Owner, asking for it: "bir yay şeklinde yarığı olan altındaki veri yi temsil eden bir akış var, aslında veri tüm arkaplan da ama yay şeklindeki yarık verinin kesilen yeri kadarını gösteriyor ve veri ışıltılı olduğu için ışıkları sızıyor".
- Tried as an HTML page with its settings open. The owner set them (his lines joined by " / "): "tek yüzey / 100% ışıltı / 110% sızan ışık / Puanta göre hız, / 10% puant = 1.0 hız / 50% puant = 4.0 hız / 100% puant = 9.0 hız / yarık derinliği açık / birde yüzdeliğe göre renkte değişim (skor rakamında)".
- Owner, of the colour by score, which the trial offered as a sliding blend or in steps: "tamamdır onaylandı 🙂 puanta göre basamaklı".
- Decided: one sheet of squares drifts under the slit; sparkle at full; the leaking light at 110% of the trial's base; the pace 1.0, 4.0 and 9.0 units a second at a score of 10, 50 and 100; the slit has depth (an inner shadow and a rim of light); the bar and the score's digits take the score's band in steps, the five bands of `pg_health_gauge_band()`, not a sliding blend.

## When does the gauge flare red? (owner, 2026-12-02, said to the architect)
- Owner: "eğer güvenlik sorunu varsa puant kaç olursa olsun ara ara kırmızı ışıltı olsun", then of how much: "çok fazla değil dikkat çekelecek kadar yeterli".
- Decided: while a security problem exists a few squares flare red now and then, whatever the score. Enough to be noticed; never a red bar.
- Architect (2026-12-02): a security problem is a failed check of the security group; a warning is not one, and a failed check of another group is not one.

## What did the architect settle around it?
- Architect (2026-12-02): both dashboards get the flow, as both draw `pg_health_gauge()`; widget 2 keeps its classic palette. The owner reported the two gauges looking different as a fault the same day (`ui/dashboard-v2-status-card-look.md`).
- Architect (2026-12-02): reduced motion gets one still frame; a light card and the card styles Neon and Glass keep strengths of their own; a browser without the script keeps the gauge as it was.
- Running sites: nothing stored changes.
- Where it is written: `ui/system-status-gauge-flow.md`.

Related: docs/memory/workflow/decisions-made-product-149.md, docs/memory/ui/system-status-gauge-flow.md, docs/memory/ui/system-status-gauge-layers.md, docs/memory/ui/dashboard-v2-status-card-look.md
