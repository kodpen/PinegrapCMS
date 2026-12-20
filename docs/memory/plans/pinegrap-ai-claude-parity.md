---
name: pinegrap-ai-claude-parity
description: Plan (owner 2026-12-20): Pinegrap AI, Claude behind it, does at least what Claude does through the app connection: one register of capabilities held by a test; PP1-PP7
priority: 6
---

## What is asked?
- Owner (2026-12-20): "pinegrap ai nin arkasında claude olduğunu en az claude kadar kabiliyete kavuşacağını garantiye alabilir miyiz". The Claude connection gained much, voice files too, while Pinegrap AI was left out.

## What differs today?
- Claude reaches the site through the external API and MCP: about 900 operations (370 reads, 480 writes, 66 deletes) under its key's scopes. It reads a request's files (`GET /workspace/messages/{id}/file/content`, `workspace/agent-files-unread-refusal.md`) and makes a canvas, a live page, an agent question and a voice message (`workspace/channel-tools-list.md`).
- Pinegrap AI has 37 tools (`ws_ai_tool_names()`). It reads the tag types the app's scopes allow (`ws_ai_readable_types()`) and writes through proposals a person applies.
- Missing in Pinegrap AI: images (#17190), any file's content, pins (#17192) and the channel summary, the agent question (`not_for`), most read families of the API.
- The model: Haiku 5.5 behind the gateway; the person's Claude app is whatever model they chose.

## Which steps?
- PP1 (L) The capability register and its test.

- PP2 (M) Inputs: images, files, PDFs, voice.

- PP3 (M) Reading: every read family Claude has.

- PP4 (L) Writing: every write family written directly (owner), a delete as a proposal.

- PP5 (M) Channel: pins, summary, notes, the agent question.

- PP6 (M) Model and gateway: the model by job, documents, web search.

- PP7 (S) The parity trial, at every release.

## Where is each step written?
- PP1-PP3 `pinegrap-ai-claude-parity-steps.md`, PP4-PP7 `pinegrap-ai-claude-parity-steps-2.md`.

## Can it be guaranteed?
- What Pinegrap AI may do: yes. PP1's test fails when Claude gains a capability that Pinegrap AI has no twin for and no written reason, the rule `ws_channel_tools()` keeps for four tools today.
- How well it does it: not by a test. Haiku answers faster and cheaper than Opus or Sonnet but reasons less; PP6 sends the hard jobs to a larger model within the month budget, and PP7 measures it.

## What waits for the owner?
- The agent question (PP5) and web search (PP6). Decided: direct writes (PP4); Haiku 5.5 for every job for now (PP6, owner 2026-12-20).
