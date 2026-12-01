---
name: new-site-design-choice
description: Plan (owner 2026-11-30, 2026-12-01): a new site's design chosen in the installer's five steps and in the panel's New design window; steps in new-site-design-choice-steps.md
priority: 6
---

## What is asked?
- Owner (2026-11-30, the architect's window): "kurulum ekranında şablon seçme adımı çok geri kalmış durumda mevcut site tasarlama özelliklerimizin hiç birisi yok, bunun içinde birşeyler düşünmek gerekebilir kullanıcı rastgele bir şablonla kurarsa zorlayıcı olabilir, şablon yerine legacy tasarımlardan birini seçerse işi daha zor çünkü livesiteden kalma legacy tasarımları silmek bile zorlayıcı, formu olan blog gönderileri vs. tam anlamıyla silinemiyor."
- Today: the installer's step 3 "Site Design" offers the templates as tiles with a look and a palette, or "Standard installation", the starter's classic pages (`platform/install-design-step.md`).
- The panel's New design window has since gained Describe it, Figma, Canva, From a document, ZIP file, Pasted markup and the start questions (`designer/new-design-window.md`). None can run before a site exists: no session, no Pinegrap AI, no files.
- The step also asks too early: "What is this site for?" comes on the first day (`ui/launch-journey.md`), after the template was picked.
- He had said it on 2026-11-28 (poll 263, `workflow/decisions-made-product-122.md`): "install dan boş gelip sora panelden seçlse mantklı olurdu".

## What did the owner decide? (2026-12-01, agent channel)
- Owner (2026-12-01, message 161): "tasarım stüdyosunda da kalsın, ek olarak kurulumda çıksın. seçilecek kurulum türü english default, turkish default daha az önemli olsun artık eski sürüm kurulumu ön planda olmasın, şablondan ve kullanıcı seçimleri ön plana çıksın." So the design choice stays in the installer and in the panel's New design window; the architect's proposal of 2026-11-30 to move it out is dropped.
- Same message: starting from the classic sample site is "2. planda teknik bilgisi olan biri tarafından … küçük bir düğmeyle bu da opsiyon gibi"; a person restoring a backup need not be asked the design; how the starter data is made ready without the two "default" choices is the architect's call.
- Owner (2026-12-01, agent question, message 170): the installer is five steps, Language, Database, Administrator, Design, Summary ("Evet, bu akış").
- Owner (2026-12-01, agent question): a new site stays closed to visitors until its first design is on the site ("Evet, kapalı olsun"); it applies to the person who leaves the design for later.
- Owner (2026-12-01, agent question): "Standard installation" stays as a choice ("Hayır, seçenek olarak kalsın").
- Architect (2026-12-01): the language chosen in step 1 is the panel's language and the starter content's; Turkish takes `turkish_default`, every other language `english_default`; the folder names are not shown.

## What must it never do?
- Touch a running site, a restored backup or the command line installation before the owner's word on it.
- Leave a new site without the pages its features need (sign-in, account, cart, checkout, search, the e-mails), whichever start is chosen: ND1 finds where each comes from.
- Add a template or change a template file: template plans are paused (`workflow/coordinator-no-plans.md`).

## Which steps?
- ND1 (census) and ND2 (the deletion faults) are built: `platform/new-site-census-starts.md`, `-leftovers.md`, `-deletes.md`.
- ND3 to ND11: `plans/new-site-design-choice-steps.md`; the screen drawn anew (owner 2026-12-01, message 177): `plans/new-site-design-choice-screen.md`.

## What is not covered?
- The installation that stops: `install-run-continues.md`.
- Moving classic styles to the Page Design Studio: built (`designer/legacy-overview.md`).

Related: docs/memory/platform/install-design-step.md, docs/memory/designer/new-design-window.md, docs/memory/ui/launch-journey.md
