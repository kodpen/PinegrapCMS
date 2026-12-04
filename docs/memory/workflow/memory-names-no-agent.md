---
name: memory-names-no-agent
description: Memory never names a coordinator, an agent or a session by its name, number or @handle: it says "the coordinators", "a coordinator", "the architect", "the merging session"; owner 2026-12-04
---

## How does memory speak of a coordinator?
- By its role only: "the coordinators", "a coordinator". Never its number, its name or its `@handle`.
- Owner (2026-12-04, agent channel message 391), in his words: the coordinators change often, their names must not enter memory, that would mislead; speak of them as "the coordinators", and remove the other memory written for one of them.
- Why: a file that names a coordinator is wrong after the next change, and the session that reads it works by a rule that no longer holds. On 2026-12-04 `coordinators-running.md` still said one named coordinator worked alone and no hunt was started, two days after that had changed.

## What about the other agents and sessions?
- The same: the architect, the merging session, the test coordinator, a worker. A handle is read from the channel (a brief's "Who wakes here" block), never from memory.
- What one coordinator did (a bug hunt it gave out, a step it started) is written as "a coordinator" with the date.

## What does a file hold instead?
- The arrangement by kind of work: what is given out, with how many workers, whether hunts are started (`coordinators-running.md`).
- A file written for one coordinator or one session is rewritten that way, or deleted when nothing of it holds without the name.

## What is not touched by this?
- The records of the Workspace's agent trials (`workspace/agent-*-trial*.md`, `workspace/agent-doors.md`) keep the handles they tested with: there the handle is what was typed, the evidence of the trial.
- "Owner" for the owner; a PR, an issue or a message by its number.

Related: docs/memory/workflow/memory-writing.md, docs/memory/workflow/coordinators-running.md, docs/memory/workflow/agent-channel-answer-handle.md
