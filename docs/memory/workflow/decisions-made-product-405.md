---
name: decisions-made-product-405
description: Decisions made, product part 405 (2026-12-26, owner; architect): three kinds of memory for assistants and agents, add-on hooks in 2027, an application's guests, a campaign's page body
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-404.md`.

## Which memory do assistants and agents read and write? (owner, 2026-12-26, said to the architect)
- His words in short: "mcp ile veya kanal asistanı olarak çağırılan bir yapay zeka kanal belleği gibi site belleğinde erişimi olan kısımları okuyup ekleme düzeltme yapabilsin"; the reason: not to carry a site's lasting facts again and again, a lasting memory for a channel and for Ask the assistant, and an MCP agent that learns the site's limits and style.
- Three kinds, his: channel memory (the channel's agents and assistants; no sensitive information), a person's memory (between a person and their assistants, whichever assistant, over MCP too; sensitive information may enter), general memory (every agent of the site reads and edits; no sensitive information). In none of them a password or a token. Agents must have passed the security and ability test. "Geliştirmek sende."
- Architect's shape, which he took with "planı yaz": a write to the general memory is asked by a card unless the person asked in so many words, the other two are written at once with an Undo; a person's memory is not read for an answer in a channel and no administrator reads it; an application is let in by two permissions, not by the test; who may use assistants reads the general memory, roles 1 and 2 write it. Plan: `plans/assistant-memory-kinds.md`.

## How does the open version's migration carry it? (owner, 2026-12-26)
- His words: "betalara dağıtılan tablo artık geçersiz olacaksa migration içinden kaldır ve yeni tabloyu ekle ... migration u şişirmeyelim", and: no code that adds a table, then drops it, then adds a second one.
- So here: no table is replaced. `ws_channel_memory` stays under its name with its rows; the new columns stand in the CREATE of their tables and one catch-up step adds them where the earlier shape ran (`decisions-made-schema-129.md`, `release/open-version-creates-last-shape.md`). Where a later job does make a table of the open version void, its create step is taken out and the new table's put in; no drop step is written for beta sites.

## When do the add-on hooks come? (owner, 2026-12-26)
- "Eklenti kancaları gerçekten de 2027.xx.x sürümüne kalacak": AH4 to AH8 of `plans/addon-hook-system.md` are not started before the release.

## May an application write to people outside by an approval request? (architect, 2026-12-26)
- A request with outside guests made by an application or an assistant waits in the channel; a staff person presses "Send" on a card that shows the addresses and the mail. Made in the panel by a person it goes as before. The application's answer says the guests wait. It is the rule that a change which writes to people is asked of a person.

## Whose right does a campaign's page body ask? (architect, 2026-12-26)
- Its maker's, when the campaign is created or its design taken again: what they may not see is empty in the preview and in the stored body, and the stored body is what goes out. A form's, a receipt's and an affiliate's mail, automatic campaigns and flow mails are drawn as before: no maker is present (`decisions-made-product-403.md`, poll 585).
