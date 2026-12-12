---
name: decisions-made-product-207
description: Decisions made, product part 207 (2026-12-11): an assistant held back by a permission its application lacks says so where it is chosen and gets the permission there on a person's yes
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-206.md`.

## What happens when an assistant's application lacks a permission? (owner, 2026-12-11, said to the architect directly)
- How it came up: in the Page Design Studio's Assistant the picker showed Claude dimmed. Its application had "Page design" for reading only; the reason was a tooltip of scope codes, the tab sent him to Assistants and agents, and Claude's row there said "Ready".
- Owner (2026-12-11): "asistanı sayfa düzenleme için set etmem 10dk mı aldı. sorun şurada buradan bizi asistan ayar sayfasına gönderiyor orayı ready yapıyorsun ama değişen yok, sonra ayarlarda aramaya başlıyorsun sonra aklına bir konu gelip deniyorsun, anahtarın yetkisi mi yetmiyor acaba? evet sorun orada çıkıyor."
- Owner (2026-12-11): "yol üstünde bunu anlatan veya otomatik yapan veya sorup anahtar yetkisini artıran hiç birşey yok."

## What is the architect's part?
- Architect (2026-12-11), of the three ways he named: it is said, and it is asked and given; it is never given automatically. An application's rights grow only on a person's yes, as everywhere in Application Access.
- The rule: a place that holds an assistant back for a permission its application lacks says so there in words, names the permission by its Application Access label, and offers "Give the permission" to a person who may open Application Access. A confirm names the application and the permission; on yes it is given and the place goes on. Anybody else reads who gives it.
- A settings row never reads plain "Ready" for an assistant that a feature of the site cannot use: the row names what it cannot do yet, with the same button.
- The giving is written to the Site Log.
- First place: the Page Design Studio's Assistant and the two rows of Assistants and agents, step SA7b of the plan `studio-assistant` (`designer/studio-assistant-permission.md`). Another place that dims an assistant for the same reason follows this rule when a step next changes it.

## What changes for a running site?
- No application gains a permission by the update. A site whose assistant lacked the permission sees the reason and the button where it saw a dimmed name.

Related: docs/memory/designer/studio-assistant-permission.md, docs/memory/api/application-access-overview.md, docs/memory/ui/settings-claude-row.md
