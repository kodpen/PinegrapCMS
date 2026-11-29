---
name: assistant-choice
description: Plan (owner 2026-11-29): the AI features that answer inside a click choose their assistant (Pinegrap AI or a model assistant) in one settings row; a cut answer is told; AC1 to AC5
priority: 6
---

## What is asked?
- Owner (2026-11-29, message 15991): "pinegrap ai özellikleri ayrıca claude ve diğer ajanlar ile değiştirme imkanı da önemli örneğin sayfa oluştururken tariften site tasarlama için pinegrap ai testlerimde başarısız oldu … asistan için kullanıcıya geniş bir kapı bırakmış olalım. ayarları dağılmasın yine belli noktalardan ayarlansın."
- What the census found (`assistant-choice-census.md`): work that waits in a queue already lets a person pick the assistant. The features that answer inside a click are fixed to Pinegrap AI: thirteen calls, the site from a description among them.
- The road to another service is built (`ws_model_running()`, `workspace/model-assistants.md`); nothing lets a feature ask for it. Drawn: `ui/assistant-choice-drawing.md`, boards A1 to A3; where a board and the steps' words differ the drawing wins.

## Which rule holds after it?
- An AI feature belongs to one group; a group is run by Pinegrap AI or by one model assistant of the site. The site chooses in one place, the row "AI features" of Site Settings › Assistants and agents. No feature screen holds a setting; it links to that row.
- One choice "Every feature" and one a group; a group never touched follows "Every feature", which is Pinegrap AI until changed.
- Architect (2026-11-29): never a silent change of service. A chosen assistant that is paused, held or gone fails the feature with its name and the way to the row; the words never go to Pinegrap AI or another provider instead. Why: the site chose that service for its terms and its cost.
- Architect (2026-11-29): Claude's routine, MCP agents and agents with a door are not offered here: they answer from a queue in minutes, a click waits seconds. Claude's models run these features as a model assistant of provider Anthropic.
- Inside an assistant's own request (`ws_model_running()` already set) a call stays that assistant's.
- A feature run by a model assistant spends nothing of the licence. The site's daily cap of drafts (`PG_AI_WRITE_DAILY_CAP`) counts both.

## What must it never do?
- Change the schema: the choice is one JSON text in `config_text` (`pg_config_text('ai_feature_assistants')`).
- Send a call without its group: a test reads every `pg_ai_chat(` under `pinegrap/` and fails for one that names none.
- Show a key; touch the queue's loop (`ws_ai_step()`), the agents' doors or what a channel allows.

## What waits on the owner?
- Whether a site without Premium may run these features with its own model assistant: agent channel poll 275 (message 16042). The architect recommends yes, after the owner's word that model assistants run on every site (`workflow/decisions-made-workspace.md`, 2026-10-27).
- AC3 and AC4 start after his answer: the architect then takes "owner's" out of AC3's line. AC1 and AC2 do not wait.

## Which steps? (tests red first; each waits for the one before it)
- AC1 (M) the groups, the stored choice, `pg_ai_chat()`'s `feature`, every call named. No screen; nothing changes for a site.
- AC2 (S) after AC1: a cut answer is told and the plan of pages gets the room its answer needs.
- AC3 (M, owner's answer to poll 275) after AC2: the row "AI features". Opened on a sandbox.
- AC4 (M) after AC3: the features' gates and words follow the chosen assistant. Opened on a sandbox.
- AC5 (S) close-out after AC4: the lasting facts and the live trial's list to `workspace/`; the plan's files deleted.
- Detail: `assistant-choice-steps.md` (AC1), `-steps-2.md` (AC2, AC3), `-steps-3.md` (AC4, AC5).

## What is not covered?
- Reply with the assistant in the chat and direct messages with an assistant: the chat plan, after poll 274; it adds its own group here.
- A choice a person: one choice a site.

Related: docs/memory/plans/assistant-choice-census.md, docs/memory/ui/assistant-choice-drawing.md
