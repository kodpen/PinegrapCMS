---
name: decisions-made-workspace-63
description: Decisions made, workspace part 63 (2026-12-03 to 12-05): the flow box "Complete with an assistant" (kind assist): proposes by default, writes as far as its permission goes, a safeguard is a setting, its schema, a picture per screen part
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-62.md`.
- The box's rules as built: `workspace/workspace-flows-assist-overview.md` and the files it names.

## What is the box for? (owner, 2026-12-03)
- Owner (2026-12-03): a flow step where an assistant looks at the site's content and changes it, on a schedule or an event: keep blog posts current, write missing translations, make a form or a page. The flow then mails a summary and writes each item's title to a channel. Pinegrap AI, Claude, a model assistant or an MCP agent may do the work.
- Built general, never for one example (`workspace/workspace-flows-adding.md`): blog upkeep was the drawing's sample only.

## Is a safeguard a wall? (owner, 2026-12-03)
- Owner (2026-12-03): "güvenlik tarafı riskli olsa da yapmak isteyen kullanıcıyı engellemek bizden götürüyor". A safeguard is a setting a person chooses per box and the site caps, never a wall; every write stays in the journal with its undo.

## What were the owner's three answers? (owner, 2026-12-03, the architect's choice cards)
- "Ayrıntılı tasarımı onaylıyor musun, Faz 1 başlasın mı?" Owner: "Onay, Faz 1 başlasın": the drawing's design and Phase 1's schema, tables `ws_assist_jobs`, `ws_assist_items` and the columns `assist_job_id` on `ws_ai_requests` and `ws_ai_changes`.
- "Yeni kutu hangi kiple gelsin?" Owner: "Önerir". A new box proposes; "Applies" is what a person chooses per area on the Permissions tab. The default level of an area is "Proposes".
- "Asistanlar akış işinde kayıtları doğrudan yazabilsin mi?" Owner: "Evet, kutunun izni kadar". Inside a job of this box an assistant of any kind may write a record itself, as far as the box's permissions and the site's ceiling go.
- Outside such a job the older rules stand: Claude writes no record itself (`workspace/claude-not-channel-agent.md`), only an app agent with a channel tier applies at once (`workspace/agent-risk-tiers.md`), an agent's brief carries the memory index only (`workspace/channel-memory.md`).

## What did the owner say on Phases 2 to 5? (owner, 2026-12-04 and 12-05)
- "Asistanla tamamla kutusunun Faz 2'si başlasın mı?" Owner (2026-12-04): "Faz 2 başlasın".
- Owner (2026-12-05): "fazların takip eden kısımları da dahil hepsini koy, bulutta da mimar var kordine eder": Phases 2 to 5 were all built as steps, given out by the coordinators, the architect answering what a step left open.
- "Faz 2 için iki küçük şema değişikliğini onaylıyor musun?" Owner (2026-12-05): "Evet, ikisi de olsun": site settings for the jobs (asked as a TEXT column `config.ws_assist_settings`; built as the `config_text` row `ws_assist_settings`, as `config` takes no new column: `workspace/workspace-flows-assist-site.md`) and the value `assist` in `ws_ai_changes.applied_by_kind`. No other schema change of the box is approved; one more is asked anew.
- Owner (2026-12-05): "ekran görüntüleride mutlaka olsun yoksa işçiler atlıyor". Every screen part of the box has its picture in `workspace/flows-assist-drawing/` (`workspace/workspace-flows-assist-drawing.md`).

## What does it change for running sites?
- Nothing until used: the box is offered only while `ws_assist_ready()`, and a flow without it runs as before. A box saved before the Permissions tab reads as "Content editor" (`workspace/workspace-flows-assist-areas.md`).

Related: docs/memory/workflow/decisions-made.md, docs/memory/workspace/workspace-flows-assist-overview.md, docs/memory/workspace/workspace-flows-assist-rules.md
