---
name: decisions-made-product-129
description: Decisions made, product part 129 (2026-11-30): the "Previous" rich text editor (TinyMCE 3) leaves; after CKEditor 4 the house writes its own editor, after the launch, beside CKEditor
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-128.md`.

## Does the "Previous" rich text editor stay? (owner, 2026-11-30, in the architect's window)
- Put to him by the architect after a proposal was examined (`ui/rich-text-editor-library.md`): TinyMCE 3.5.10 of 2013 still ships behind Site Settings › Appearance › Rich-text editor › Editor version "Previous".
- Owner: "\"Previous\" editör kalksın kullanan benim müşterim yok, belki livesiteden gelme ihtimali olanlarda olabilir ancak onlarda çokta sorun değil".
- Decided: the "Previous" editor leaves the package; every site writes with the current editor.
- Running sites: a site set to "Previous" gets the current editor with the upgrade. What was written with TinyMCE is HTML the current editor opens; nothing stored is changed.
- The step: RE2 of `plans/rich-text-editor-update.md`. The `page_editor_version` column stays in place, read no more: dropping it is a schema change nobody asked for.

## What follows CKEditor 4? (owner, 2026-11-30, in the architect's window)
- Owner: "sanırım uygun kendi editörümüzü yazacağız, bunun dışındaki herşey ücretli veya kısıtlayıcı."
- Owner: "ckeditör daha önce büyük iş diye dokunulmadı, lansman sonrası ele alırız, ckeditöre ek yeni kendi editörümüzü yazarız, hem yapay zeka vs. özellikleri de katarız hem de pinegrap geneli alternatif alanlarda da kullanırız (md dosyası oluşturma ve notları yazmak için gibi)".
- Owner: "notlar için zaten bir editör ufaktan şekillenmeye başladı, özellikleri kullanıldığı alana göre değişken olan bir editöre evrilme ihtimali bile değerlendirelilebilir".
- Decided: no third-party editor replaces CKEditor 4. The house writes its own after the launch (`after-launch-roadmap.md`), beside CKEditor, which stays where it is, on 4.22.1 once RE1 lands.
- Left open by him, "to be evaluated": whether it is one editor whose tools change with the place it is used in. The shape the architect proposes: `ui/rich-text-editor-own.md`.
- Running sites: nothing changes before that plan is written and its steps land.

Related: docs/memory/workflow/decisions-made-product-128.md, docs/memory/ui/rich-text-editor-library.md, docs/memory/plans/rich-text-editor-update.md
