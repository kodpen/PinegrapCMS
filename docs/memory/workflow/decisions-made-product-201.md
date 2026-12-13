---
name: decisions-made-product-201
description: Decisions made, product part 201 (2026-12-10): Pinegrap AI gets a daily digest set in Site Settings and shown on the Assistant card; asking on every screen after the launch; no work by itself
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-200.md`.

## Which wider uses of Pinegrap AI are built, and when? (owner, 2026-12-10, said to the architect directly)
- Asked after the plan that lets Pinegrap AI read mail, figures and other records (the plan `agent-reach`); the architect put three directions to him: a daily digest, a question box on every panel screen, work the assistant runs by itself.
- A daily digest: yes. His words: "Günlük özet ayarlardan açılabilir, birde bunun bir widgetı olur veya ajan widgetinda yanıtı görünür ve widget geliştirilir". It is switched on in the settings (off until then), and it is shown on the dashboard, in a card of its own or in the Assistant card, which is improved with it. Plan: `plans/assistant-daily-digest.md`; the architect chose the Assistant card.
- Asking on every panel screen: after the launch, with its plan written now. His words: "Her panel ekranında soru yu lansman sonrasına bırakalım. ama plan yazılsın." Plan: `plans/panel-ask-assistant.md`. He opened it before the launch on 2026-12-13 (`decisions-made-product-230.md`).
- Work the assistant runs by itself: not built. His words: "Kendi başına iş yürütme dışarıda kalsın." What a flow's "Complete with an assistant" box does stays as it is; a change still reaches the site only through a card a person approves.
- Before: Pinegrap AI answered only where it was asked, in a channel, on a task or a note, and on the dashboard's chat box; the only daily summary was Claude's (`workspace/workspace-claude-daily-summary.md`).

## Does a small setting get a table of its own? (owner, 2026-12-10, said to the architect directly)
- No. Asked "Küçük ayarlar için ortak bir ayar tablosunu şema sorusu olarak hazırlayayım mı?", he answered "Evet, hazırla": small settings share one settings table, a table is not opened for each.
- That table exists: `config_text` (`data/config-table-no-varchar.md`). So the daily digest's setting is one JSON row of it and needs no schema change.
- This replaces his answer "Yeni küçük tablo" to channel message 1425 of the same day, which offered a table `ws_digest` or no storage at all: the architect had left `config_text` out of the options. No table `ws_digest` is made.
- Why: a single-row table for each setting grows the schema for nothing; a table of its own is for records, such as `page_item_translations`.
