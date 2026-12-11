---
name: decisions-made-product-206
description: Decisions made, product part 206 (2026-12-11): the command line still takes PG_INSTALL_STARTER=turkish_default once the folder has left the package, and installs the classic sample site in Turkish
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-205.md`.

## What does PG_INSTALL_STARTER=turkish_default answer once the folder is gone? (owner, 2026-12-11, poll 101, agent channel message 1573)
- How it came up: the plan `install-baseline` takes the starter folder `turkish_default` out of the package (`decisions-made-product-203.md`: no starter dump per language, the classic sample site in English only). The command line and Docker installation name a starter folder in `PG_INSTALL_STARTER`, and a script written for a Turkish site names `turkish_default`. The command line installs only the classic sample site.
- Asked: "`turkish_default` klasörü paketten çıkınca, komut satırından ya da Docker'dan `PG_INSTALL_STARTER=turkish_default` ile kurulum isteyen biri ne alsın?"
- Owner (2026-12-11): "Kabul edilsin, klasik site Türkçe panelle". The choice as it was put to him: "Ad eski ad olarak tanınır: İngilizce klasik örnek site kurulur, yazılım dili Türkçe olur, çıktıya bir satır not düşer. Eski betikler ve Docker kurulumları bozulmaz; içerik İngilizce gelir."
- Not chosen: the name meaning an empty Turkish site on the new path (baseline, words and region in Turkish, no sample page), which would add the new path to the command line; an error that stops the installation and names `english_default` with `PG_INSTALL_LANGUAGE=tr`.

## What is the architect's part?
- Architect (2026-12-11): the result equals what the installation screen gives for Turkish with the classic sample site: `english_default` loaded, every version run, the software language Turkish.
- `PG_INSTALL_LANGUAGE` wins when it is set; without it the old name gives Turkish.
- The output gains one line saying the name is an old one and the sample content is English. The run does not fail for it.
- The help text of the command names `english_default` alone.
- A `turkish_default` folder that is still in `data/backups` of an installation is loaded as today: the old-name rule holds only where the folder is missing.

## What comes later? (owner, 2026-12-11, agent channel message 1575)
- Owner (2026-12-11), after the vote: "tam anlamadım ama turkish_default çokta gerekli değil, bence. çözümü installatron gibi kuruculara ileride tek tık kurulum yaptıracağız. o zaman yeni tip kurulumlr yapılacak dockerda o mantıkla olabilir".
- Architect's reading: the vote stands, as the small rule that keeps an old script running. The lasting answer is the new path (baseline, words and region, a template or "later") on the command line, which one-click installers and Docker then use. It is not planned yet and no step of `install-baseline` builds it.

## What changes for a running site?
- Nothing: a running site is not installed again, and its own `data/backups` folders stay. A script or a Docker set-up that names `turkish_default` keeps working; the site it installs has English sample pages where it had Turkish ones.

## Where does it stand?
- Built by step IB7 of the plan `install-baseline` (`plans/install-baseline.md`), which also deletes the folder from the repository. The lasting lines go to `platform/install-overview.md` at the plan's close-out.

Related: docs/memory/workflow/decisions-made-product-203.md, docs/memory/platform/install-overview.md
