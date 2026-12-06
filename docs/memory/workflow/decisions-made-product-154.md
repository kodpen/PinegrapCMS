---
name: decisions-made-product-154
description: Decisions made, product part 154 (2026-12-04): the site problem report is built before the launch; new design templates still wait while the shipped ones are polished for what they lack
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-153.md`.

## Is the site problem report built before the launch? (owner, 2026-12-04, agent channel message 298)
- Before: the plan waited until after the launch, SR1 apart (his words of 2026-12-02, `plans/site-problem-report.md`).
- Asked how many steps are left, the architect listed those put after the launch: add-on hooks (AH4 to AH8), the site problem report (SR1 to SR6), the Claude plugin bundle (CB3, CB5), GitHub's acting part. His answer: "Eklenti kanca ve Claude kanca ve github disindakilere hemen yapalım".
- Decided: the site problem report is built now. The add-on hooks, the Claude plugin bundle and GitHub's acting part stay after the launch (`after-launch-roadmap.md`).
- Architect (2026-12-04): the roadmap's two entries without steps, the house's own rich text editor and the split of the designer's core, were not in the list he answered and stay after the launch.
- Not decided by it: SR3's `config` column and the plan's open questions, each asked of him before its step is freed (`plans/site-problem-report-steps.md`).

## Which design template work runs? (owner, 2026-12-04, agent channel messages 298 and 302)
- His words: "tasarım şablonları ekleme işi beklesin ama bir yandan tasarım şablonları cilalamaya girelim, sen bir ön inceleme yap çünkü sablonlarda eksikler var mesela randevu sistemi var, randevu sistemi hiçbir gerekli şablonda yok, seçilen şablona göre bazı site özellikleri otomatik açılsa ve o şablona girse iyi olur".
- Decided: no new design template is started; the shipped templates are polished, and the polish covers what a template lacks, not only its look.
- What he wants looked at: a trade that takes appointments gets the booking system in its template, and the features a template needs are switched on when it is chosen.
- The architect's review: `designer/design-template-install-gaps.md` (agent channel note, message 299).
- Shown the review, he widened it (message 302): "süper, benzer şekilde diğer şablonlarda randevuda olduğu gibi sonradan geliştirilen özellikler yok onlar içinde belirle ve gerekenleri güncelleyelim. güncelleme girilen her şablonuda geliştirelim özgün görünümlere odaklanalım" and "yeni tema renkleri ve görünümleri ekleyelim, renk opsiyonlarını sen genişlet, şu anki kombinasyonlar hoş değil".
- Decided by it: every feature built after the templates is looked for in every template and added where the trade needs it; a template that is updated also gets a look of its own, with motion; new theme colours and looks are added, the colour choices widened by the architect.
- Architect (2026-12-04): his "süper" answers the review's proposal (message 299), which had a template switch its features on and a booking template made with sample services, staff and hours; built as TF1 and TF2 (`designer/design-template-features.md`, `designer/design-template-booking.md`).
- What a second template does to the first one's pages and what a deleted design leaves: `decisions-made-product-157.md`. The new palettes and looks: `decisions-made-product-156.md`.

Related: docs/memory/workflow/decisions-made-product-153.md, docs/memory/plans/site-problem-report.md, docs/memory/workflow/after-launch-roadmap.md, docs/memory/workflow/coordinator-no-plans.md, docs/memory/designer/design-template-install-gaps.md
