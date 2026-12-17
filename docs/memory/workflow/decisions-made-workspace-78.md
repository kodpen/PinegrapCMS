---
name: decisions-made-workspace-78
description: Decisions made, workspace part 78 (2026-12-18): a call whose background effect cannot run sends no picture and tells the person; the camera's own picture never goes while an effect is chosen
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-77.md`.

## What does a call send when its background effect does not run or stops? (owner, 2026-12-18, poll of agent channel message 3345)
- Before: nothing noticed it. On 2026-12-18 a PC with Chrome 158 sent an empty picture for a whole call with "Remove background" or "Blur background" on (message 3337), and at a call's start the camera's own picture went out while a remembered effect loaded.
- Offered: no picture, and the person is told; the camera's own picture, and the person is told. Owner: "görüntü gitmesin kişi uyarılsın ancak bu sorunu ayrıca ele alalım geliştirelim".
- The chosen option's words, not his: the room is never shown ("Oda hiçbir an görünmez"), and the picture is held while the effect loads at the call's start too.
- So: while an effect is chosen the camera's own picture is never sent. A remembered effect holds the camera until its first drawn frame. An effect given up (it could not start, or it stalled) turns the person's camera off as the camera button does, its mark on every tile, and says why; turning the camera on tries the effect again, turning the effect off sends the camera's picture. A remembered effect that is not offered here starts the call with the camera off and says so.
- The architect's reading of "ayrıca ele alalım geliştirelim": the effect's soundness and quality are a piece of work of their own, issue #16136 (a stalled effect noticed, one effect at a time, frames that follow the camera, a steadier mask). Not built when this was written: `workspace/calls-background.md` describes the effect as it runs until that issue's PR lands.
- No schema.

Related: docs/memory/workflow/decisions-made.md, docs/memory/workspace/calls-background.md
