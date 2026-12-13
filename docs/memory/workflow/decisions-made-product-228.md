---
name: decisions-made-product-228
description: Decisions made, product part 228 (2026-12-13): a Site Settings section "Maintenance scan" holds the tools and the Security Scan; only ticked problems are fixed; a scheduled scan only reports
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-227.md`.

## Is there one maintenance scan? (owner, 2026-12-13, in the architect's window)
- His words, with a picture of the System Status card's tools: "görsel 2 deki araçları ve güvenlik taramasını tek seferde yapan bir bakım taraması isimli bir ayar sayfası sekmesi yapsak olur mu? günlik haftalık, aylık veya manuel elle tarama imkanı olsun. modern arayüzlü. sorunları listeler tek tıkla hepsini çözer."
- Decided: yes, built by `plans/maintenance-scan.md`. Its name is "Maintenance scan" ("Bakım taraması").

## Where does it live? (owner, 2026-12-13, agent channel poll 123, message 2147)
- Asked: a new section holding both; a summary only, both staying where they are; not built.
- His answer: the first choice, "Yeni bölüm, ikisi oraya taşınsın".
- Decided: Site Settings gets a section of its own. The Tools row of Updates and maintenance (owner 2026-11-30, `ui/settings-maintenance-tools.md`) and the Security Scan row of Firewall and HTTPS move into it; a line with a link stays at each old place.
- This changes part 102's "her birisi için ayrı ekranlar karmaşayı artırıyor" for the scan's place only: the scan and the tools now share one section. The rest of part 102 stands.

## What does one click fix? (owner, 2026-12-13, agent channel poll 124, message 2148)
- Asked: only the safe fixes; everything, quarantine included; no fix for several at once.
- His answer, in his own words: "diğerlerini de bulsun ama kullanıcı checkboxlarını işaretlemezse çözmesin."
- Decided: the scan finds and lists every problem; each line has a tick box; the button fixes only the ticked lines. Nothing unticked is touched.
- Architect's reading (2026-12-13), not his words: a fix that can be made again or undone (caches, server rules, write permissions, CA bundle, table repair, retired release files) comes ticked; one that moves a file to quarantine, or changes a key, an account or a setting, comes unticked.
- Part 102's rule stays: the scan itself only reads, and quarantine is a person's click. A tick and the button are that click. The API and MCP still fix nothing.

## What does a scheduled scan do? (owner, 2026-12-13, agent channel poll 125, message 2149)
- Asked: scan and report only; scan and make the safe fixes itself.
- His answer: the first choice, "Yalnız tarasın ve bildirsin".
- Decided: a scan on a schedule (daily, weekly, monthly) writes what it found to the list and sends the operations alert; it fixes nothing. A fix always waits for a person. "By hand only" is the fourth choice of the schedule.

## Do maintenance tools send the person to another screen? (owner, 2026-12-13, in the architect's window)
- His words: "bir de dosya temizliği için clean_up sayfasına gidiyor ya onu da gitmek yerine yerinde temizleme yapalım, listeyide yerinde göstersin. bu tarz bakım zıplamalarını bitirelim".
- Decided: Clean Up shows its list and deletes inside the section; the person is not sent to `clean_up.php`. The other maintenance lines follow the same rule.
- Architect's reading (2026-12-13): a line whose way out is one action gets that action in place; a way out that is a screen of work of its own (Software Update, Backups, Database Engine) keeps a link, and the line says in place what is wrong.

## What does this mean for a bug hunt or an audit?
- Until the plan's steps land, the Tools row and the Security Scan row at their old places are not a finding.

Related: docs/memory/workflow/decisions-made-product-102.md, docs/memory/plans/maintenance-scan.md, docs/memory/waf/security-scan-overview.md
