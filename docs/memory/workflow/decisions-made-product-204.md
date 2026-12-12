---
name: decisions-made-product-204
description: Decisions made, product part 204 (2026-12-11): the Studio's Assistant as a tab with richer tools, the Console by permission, Context and allowance meters; a repeating task whose setter left; #14818
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-203.md`.

## Where does the Studio's Assistant live, and what does it do? (owner, 2026-12-11, said to the architect directly)
- Owner (2026-12-11): "sayfanın üstünde card gibi açılmak yerine yan options panelinde sekme gibi olsun, daha zengin özellikler istiyorum, seçilen alanı düzeltme, seçilen sayfayı düzeltme, tüm tasarımda düzeltme, sayfa bilgilerini düzeltme, tasarım bilgilerini düzeltme, bulma değiştirme, yapay zekanın api üzerinden sayfa içeriğini tıklayıp test etmesi, tek komutla tüm siteyi üretme".
- Owner (2026-12-11), on pictures and parts: "ihtiyaç duyduğu görsel alnları için artifact canvası kullanarak oraya uıygun görsel üretip yerleştirmesi", "görsele metin ekleyerek de ekleyebilsin", "hazır kullanımına uygun bileşenlerden faydalanma özelliğide olmalı".
- Owner (2026-12-11), on the guide's limit: "4kb sınırı bir şekilde esnemeli". The limit of a topic stays; recipes are sub-topics read when needed.
- Owner (2026-12-11), on files: "dosya ekle, dosya seç (yüklü dosyalardan), klasör seç (yüklü klasörlerden) ... kanaldaki gibi metin kutusuna düşer ve sohbetle gider"; a picture uploaded inside a design "tasarımın klasörüne düşer".
- Built by plan studio-assistant (`designer/designer-assistant-overview.md`). Owner (2026-12-11, agent channel poll 99, message 1542), on its sheet: "Onaylıyorum, başlasın".

## May the assistant use the Console? (owner, 2026-12-11, said to the architect directly)
- Owner (2026-12-11): "ajan console u da takip edebilsin ... consola ajan birşey girebilir, console üzerinden bir test yürütebilir", then, to the architect's three grades: "console kullanma izni istese? ... sana nasıl güveniyorsam onada güvenirim".
- So: reading the Console needs no permission; running a line asks the person. The architect's part: the answers "For this session", "This time", "No", asked only of a Designer or an Administrator, every line shown in the Console's list, the grant ending with the page.
- Why a permission and not a rule: a line runs as the person who has the Studio open, and the assistant also reads what visitors wrote.

## How are Context and the allowance shown? (owner, 2026-12-11, said to the architect directly)
- Owner (2026-12-11): "adına bağlam deriz, claude ai deki sohbetteki gibi sayaçla gösteririz", and "günlük/aylık token sınırı (yüzdelik olarak gösterilsin)".
- Owner (2026-12-11): "aylık = günlik x ay gün sayısı". No monthly allowance is added to the licence or the gateway.
- The architect's part: the month's use is this site's own count, said in the row's help.

## Who is a repeating task's copy made as once its setter has left? (owner, 2026-12-11, agent channel poll 98, message 1531)
- Owner (2026-12-11): he chose "Atanan kişi adına sürsün". The copy is made as the newest copy's assignee still on the team, and the task's people get a line saying so; with no assignee left the series stops and the task's channel is told. Not chosen: stopping with a notice, a site administrator's name, the Site Log line alone. Issue #14887.

## How long does an update wait on a lasting engine error? (#14818)
- The owner left it to the architect. Architect (2026-12-11, agent channel message 1533): HTTP 400, 401 and 403 from Google end the update at once and the fallback engine takes over; 429, 5xx and a rate or quota reason under any status are retried.

Related: docs/memory/designer/designer-assistant-overview.md, docs/memory/designer/studio-assistant-drawing.md, docs/memory/core/content-translation-fallback-engine.md
