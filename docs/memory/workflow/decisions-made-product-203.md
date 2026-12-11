---
name: decisions-made-product-203
description: Decisions made, product part 203 (2026-12-11): a new site no longer starts from a starter dump per language; the classic sample site stays in English only; sample data comes from the template
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-202.md`.

## Does every language get a starter dump of its own? (owner, 2026-12-11, said to the architect directly)
- How it came up: a new installation loads a starter dump of 2021 and runs every version since. The owner proposed to ship an upgraded backup instead and named its danger himself: "en default tr default de default xxxxx. diye giderse bu bizim sonumuz olacak çünkü onlarca dil daha eklemeyi planlıyorum ilk kurulum içine hepsini yığmak mantıksız ki legacy sayfa kopyası bunlar".
- Owner (2026-12-11): "legacy de sadece ingilizce kalsın bence. diğer dillerdeki default olmasın." The classic sample site is offered in English only; `turkish_default` leaves the package and no dump is added for another language.
- Owner (2026-12-11): "legacy dışındaki seçimde, onun dışında herşey kullanıcının seçtiği dile uygun olarak gelse. nasıl ele alacağımızı sen değerlendir. sadece mevcut yapılarda bozulmalara sebep olmayalım. install ekranı yedeği geri yükleyebilsin. yeni bir kurulum legacy seçilirse yine adımları koşabilir".
- Why: dozens of languages are to come, and a dump a language would multiply copies of classic pages. The classic site stays only because the visual designer cannot yet convert its PHP code; it is still on Bootstrap 3 and will probably be removed later (his words, no date).
- Decided with it: the installation screen keeps restoring a backup; a new installation that takes the classic sample site still runs every version's steps; nothing changes on a running site.
- How it is built is the architect's: `platform/install-baseline-why.md`.

## What sample data does a new site get? (owner, 2026-12-11, said to the architect directly)
- Owner (2026-12-11): "examples yine olsun", "görseller ve dosyalar atılabilir", then "onlar hiç bir yerde gerekli değil, sadece 10-15 kullanışlı örnek görsel bırakırız bunlar kullanıcının hızlıca kullanması için olur".
- The architect proposed that the starter's 27 sample products are not carried either, since a template with a shop brings its own in the chosen language. Owner (2026-12-11): "planın yerinde bu şekilde işleriz."
- Owner (2026-12-11): "afiş gibi kullanılmış bir görsel varsa artifact canvas tan yapılmış olsa zenginlik katabilir". A poster-like sample picture is an Artifact Canvas document, not a flat file.
- The classic sample site keeps its own sample data and files.

## Was 2026.11.0 tried on real sites? (owner, 2026-12-11, said to the architect directly)
- Owner (2026-12-11): "bellek yanılıyor. 2026.11.0 defalarca gerçek sitede denendi." The architect's reading of 2026-12-04 that its proof came only from sandboxes was wrong and is taken out of `decisions-made-product-162.md`.

Related: docs/memory/platform/install-baseline-why.md, docs/memory/platform/install-overview.md, docs/memory/workflow/decisions-made-product-151.md
