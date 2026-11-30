---
name: new-site-design-choice
description: Plan (owner 2026-11-30): a new site's design chosen in the panel's New design window, not in the installer's old step; the classic sample site that cannot be cleared; ND1, ND2
priority: 6
---

## What is asked?
- Owner (2026-11-30, the architect's window): "kurulum ekranında şablon seçme adımı çok geri kalmış durumda mevcut site tasarlama özelliklerimizin hiç birisi yok, bunun içinde birşeyler düşünmek gerekebilir kullanıcı rastgele bir şablonla kurarsa zorlayıcı olabilir, şablon yerine legacy tasarımlardan birini seçerse işi daha zor çünkü livesiteden kalma legacy tasarımları silmek bile zorlayıcı, formu olan blog gönderileri vs. tam anlamıyla silinemiyor."
- Today: the installer's step 3 "Site Design" offers the templates as tiles with a look and a palette, or "Standard installation", the starter's classic pages (`platform/install-design-step.md`).
- The panel's New design window has since gained Describe it, Figma, Canva, From a document, ZIP file, Pasted markup and the start questions (`designer/new-design-window.md`). None can run before a site exists: no session, no Pinegrap AI, no files.
- The step also asks too early: "What is this site for?" comes on the first day (`ui/launch-journey.md`), after the template was picked.
- He had said it on 2026-11-28 (poll 263, `workflow/decisions-made-product-122.md`): "install dan boş gelip sora panelden seçlse mantklı olurdu".

## What does the architect propose? (2026-11-30, not decided)
- The design leaves the installer: five steps, a site without sample pages. On the first day, after "What is this site for?", the set-up card's first step "Choose your design" opens the New design window, the templates of that purpose first. One place for every start, so the installer cannot fall behind again.
- Not proposed: building the starts into the installer (each start twice, most of them impossible there), or keeping the step and adding a "change design" door (two places stay, and one template's pages stay behind when another is chosen).

## Which answers are the owner's? (his word in the architect's window, or a poll once an agent channel is set up)
- Does the design choice move from the installer to the first day? Proposed: yes.
- Is a new site closed to visitors ("being set up") until its first design is on the site? Proposed: yes, his own condition of 2026-11-28; poll 263 said no while the installer chose the design.
- Does "Standard installation" leave new installations? Proposed: yes; classic styles stay in the panel for running sites and restored backups.

## What must it never do?
- Touch a running site, a restored backup or the command line installation before the owner's word on it.
- Leave a new site without the pages its features need (sign-in, account, cart, checkout, search, the e-mails), whichever start is chosen: ND1 finds where each comes from.
- Add a template or change a template file: template plans are paused (`workflow/coordinator-no-plans.md`).

## Which steps? (each waits for the one before it)
- ND1 (M) census on a sandbox, nothing built: a starter site with its pages removed as a template installation removes them (`pg_idt_remove_starter()`): what each start leaves it without; what a second template leaves behind of the first; what the classic sample site cannot delete from its own screens (a classic design, a blog post with a form, whatever else is met), each with its cause. Written to `platform/` with the steps it proposes.

- ND2 (M) after ND1: the deletion faults the census found, each fixed in its own screen's code, tests red first. Needs no answer.

- The steps after them: written by the architect from the census and the three answers.

## What is not covered?
- The installation that stops: `install-run-continues.md`.
- Moving classic styles to the Page Design Studio: built (`designer/legacy-overview.md`).

Related: docs/memory/platform/install-design-step.md, docs/memory/designer/new-design-window.md, docs/memory/ui/launch-journey.md
