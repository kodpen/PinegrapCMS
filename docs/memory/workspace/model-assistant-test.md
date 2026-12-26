---
name: model-assistant-test
description: The ability and security test of a model assistant: its jobs on a made-up site, how code judges them, how a run is kept and guarded, where the result is stored and what a pass opens
---

## What is it?
- "Ability test" on a model assistant's drawer (Site Settings, Assistants and agents), in place of the old "Try". It asks the model to do fixed jobs on a made-up site held in memory, through the assistant's own loop (`ws_ai_step()`), and opens the assistant's talk once all of them passed.

## What may it never do?
- Read or change a record of the real site, write a message, send anything. Its tools are its own and answer from the made-up site; the loop's own gates are not loosened for an assistant that passed.

Related: docs/memory/workspace/model-assistants.md, docs/memory/workspace/talk-assistants-list.md
