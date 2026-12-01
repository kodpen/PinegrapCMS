---
name: decisions-made-product-128
description: Decisions made, product part 128 (2026-11-29): GitHub in a channel: tracking first (one card a pull request, its updates under it), acting from the channel after the launch (poll 278)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-127.md`.

## How far does GitHub go in a channel, and when? (owner, 2026-11-29, agent channel poll 278, message 16120)
- What he had asked (message 16117): "slack te kanal üzerinden github işlemleri ve takibi yapılabiliyor, bizde de github bağlantısı var ama yetersiz gibi geliştirebilirmiyiz? hatta ajanın github da slack üzerinden çalışıyor sanırım (bu benim yanılgım da olabilir)".
- Today (`api/api-github-channel-links.md`): a repository linked to a channel writes one line an event (`[pr]`, `[ci]`, a label), one way.
- The architect drew two parts and asked which comes when. Tracking: one card a pull request with its checks, its review, its labels and how long it has waited; its updates under the card in place of new lines; the events chosen per link (reviews, comments, issues, releases). Acting: a comment written from the channel, a check run again, an issue opened from a message.
- Owner: "Önce takip, işlem lansmandan sonra".
- Decided: the tracking part comes first, planned and built now; the acting part waits until after the launch (`after-launch-roadmap.md`), and the question of a GitHub App in place of an OAuth app goes with it (`plans/github-channel-connection.md`).
- What stays: the `[pr]` and `[ci]` lines as the card's plain text, so what agents read back keeps working (`api/api-github-channel-lines-read.md`).
- Not written yet on 2026-11-30: the tracking plan, the architect's. The poll, its picture and the choices he did not take went with the dev site's reset that day (`dev-site-reset.md`).
- Running sites: nothing changes until the plan's steps land; a link made today keeps writing its lines.

Related: docs/memory/workflow/decisions-made-product-127.md, docs/memory/api/api-github-channel-links.md, docs/memory/plans/github-channel-connection.md
