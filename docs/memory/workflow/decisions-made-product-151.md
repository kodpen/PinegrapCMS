---
name: decisions-made-product-151
description: Decisions made, product part 151 (2026-12-01): a new site's design chosen in the installer and the New design window; five steps; classic sample site a small choice; closed until a design
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-150.md`; the installer's earlier entries: `decisions-made-product-122.md`, `decisions-made-product-35.md`.

## Where is a new site's design chosen? (owner, 2026-11-30 and 2026-12-01, agent channel)
- Owner (2026-11-30, the architect's window), asking: the installer's template step lagged behind the site-design features; a random template is hard to live with, and a legacy design is harder, as its blog posts with forms could not be fully deleted.
- The architect proposed moving the choice out of the installer into the panel. Owner (2026-12-01, message 161): "tasarım stüdyosunda da kalsın, ek olarak kurulumda çıksın. seçilecek kurulum türü english default, turkish default daha az önemli olsun artık eski sürüm kurulumu ön planda olmasın, şablondan ve kullanıcı seçimleri ön plana çıksın."
- Decided: the design choice stays in the installer and in the panel's New design window; templates and the person's choices come first; the old starter is no longer in front.
- Same message: the classic sample site is "2. planda teknik bilgisi olan biri tarafından … küçük bir düğmeyle bu da opsiyon gibi"; a person restoring a backup is not asked the design.
- Built: `platform/install-design-step.md`.

## How many steps has the installer? (owner, 2026-12-01, agent question, message 170)
- Owner: "Evet, bu akış". Five steps: Language, Database, Administrator, Design, Summary. This replaces the six steps part 122 still names.
- Built: `platform/install-five-steps.md`.

## Is a site whose design is left for later open? (owner, 2026-12-01, agent question)
- Owner: "Evet, kapalı olsun". A new site installed with the design left for later stays closed to visitors until its first design is on the site. A template or the classic sample site opens from the first minute, as poll 263 left it (`decisions-made-product-122.md`).
- Built: `platform/install-design-later.md`.

## Does "Standard installation" stay? (owner, 2026-12-01, agent question)
- Owner: "Hayır, seçenek olarak kalsın". The starter site stays a choice of the Design step, as the small "Install with the classic sample site (advanced)".

## Is the screen drawn anew? (owner, 2026-12-01, message 177)
- Owner: "kurulum ekranını baştan yaratalım modern hatlarla ve kullanım kolaylığıyla ayrıca arayüz layoutuna uygun bootstrap 6 ile". Built: `platform/install-screen-frame.md`.

Related: docs/memory/platform/install-overview.md, docs/memory/workflow/decisions-made-product-122.md, docs/memory/designer/new-design-window.md
