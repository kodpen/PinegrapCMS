---
name: assistant-windows-list
description: The one list of the windows a person asks an assistant in and the tool groups each offers, for Pinegrap AI and for Claude; a missing group is a row with its reason; what the test finds
---

## Where can a person ask an assistant, and what can it do there?
- Owner (2026-12-24, `plans/flow-draft-in-assistant.md`): "asistan penceresi aslında tek tip sadece kanaldaki direkt mesaj alanı farklı o da ekranı görmesi vs. gereksiz olacağı için ancak asistanın diğer kabiliyetleri genel olarak ortak olmalı"
- So the assistant is one: a tool group is offered in every window, and a window that lacks one has a row with the reason in the list.
- The list is code, `includes/workspace/assistant_windows.php`: the windows, the groups each lacks and why. A window or a tool group that is not in it fails `tests/assistant_windows_test.php`.

Related: assistant-permission-card.md, assistant-talk-overview.md, workspace-ai-step-size.md, pinegrap-ai-parity-register.md
