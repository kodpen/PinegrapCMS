---
name: decisions-made-product-126
description: Decisions made, product part 126 (2026-11-29): Excel editor formulas at the calculator's level (poll 276); presentations as a canvas with scenes; an assistant posting a form whole over MCP
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-125.md`; the next: `decisions-made-product-127.md`.

## At which level are formulas in the Excel editor? (owner, 2026-11-29, agent channel poll 276, message 16051)
- His words before the poll (the architect's window): "sayı diyorum alana metin olsa da bir işe yaramıyor. ayrıca formülleri de kullanmayı düşünebiliriz (excel ayarında olmasada kanaldaki tablo ayarında olur değişkenli kullanım dahil)".
- Asked with the two levels drawn side by side. Owner: "Hesap makinesi düzeyi". Not chosen: "Beş işlev kalsın".
- Decided: a simple formula may also hold comparisons, `^`, percent, IF, IFERROR, AND, OR, NOT, ROUND, ROUNDUP, ROUNDDOWN, ABS, SQRT, POWER, MOD, PRODUCT, MEDIAN. With SUM, AVERAGE, MIN, MAX, COUNT that list is the limit; a further function is a new decision. It widens poll 235's five functions (`decisions-made-product-115.md`).
- The architect's, not his words: each result equals Excel's and where Excel and the calculator differ the sheet follows Excel; PMT and INSTALLMENT stay the calculator's. Built: `platform/office-sheet-formulas.md`.
- His first sentence (a number format does nothing) was a fault, not a choice: issue #12542.
- Running sites: a formula of a file that is now simple becomes open and is worked out again on the save of a changed sheet; nothing else changes.

## What is a presentation? (owner, 2026-11-29, the architect's window)
- His words: "sunum oluştur düğmemiz yok, sunum hazırlayabiliyoruz ama yeni ekleyemiyoruz, artifact a birden fazla tuval ekleme izin verelim görsel çıktılar için seçilen tuval çıktı alınır, sunum için tüm tuvaller, ayeıca sunumlarda görüğntleme alanlarında otomaitk oynatma gibi seçenekler olsun."
- Decided by those words: a "New presentation" door; a picture output takes the chosen one, a presentation's output takes all; playing by itself is an option where a presentation is shown.
- The architect's reading, not his words: the "canvases" he asks for are the scenes a canvas already holds (up to 50), so a presentation is a canvas with scenes and the screen's word stays "scene"; no new kind of file.
- Also the architect's reading: his 2026-11-01 decision stands (#4714: nothing published on the site, no share link); these words ask for neither. Built: `ui/canvas-presentation-doors.md`.
- The slide strip that scrolls sideways, his third point: issue #12541.

## What may a connected assistant do with a form? (owner, 2026-11-29, the architect's window)
- His words: "mcp ile bağladığım claude uygulaması form alanlarını doldurup gönderebilsin. … form gövdesi richtext editorse html giriliyorsa bunu görsün, sitenin o formunun bulunduğu çerçeve de kendisine gösterilsin, ve claude desktop uygulamasından kusursuz bir blog yayını geçilebilsin."
- And: "bir forma yanıt ekledik ama api tarafı yeterli mi? mcp den form a yanıt ver desem bu başarılı olur mu?"
- Decided by those words: the API writes a form whole, tells each field's kind and limits and the frame a record is drawn in. Built: `api/api-form-submission-writes.md` and its links.
- The architect's, told to him in the same window: the rich text filter is not loosened for an API caller; the frame is facts and an address, not a picture of the page; the reply is sent only by a person's connection under a scope of its own, by his rule for mail (2026-11-14, `decisions-made-workspace-26.md`).
- Running sites: nothing changes until a step lands; no existing key gains the reply.

Related: docs/memory/workflow/decisions-made-product-125.md, docs/memory/platform/office-sheet-formulas.md, docs/memory/ui/canvas-presentation-doors.md, docs/memory/api/api-form-submission-writes.md
