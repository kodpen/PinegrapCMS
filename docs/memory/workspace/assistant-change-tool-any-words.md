---
name: assistant-change-tool-any-words
description: Pinegrap AI can propose a change whatever verb the request uses: the short propose_change every step is sent, what its first call brings, what sends "I have no tool" back once, what it costs
---

## Why did the assistant say it had no tool for a change?
- `propose_change` was offered only when the request held a word stem of the `change` group (`ws_ai_tool_groups()`); otherwise it was one name in the line of `load_tools`, and a model told the person it cannot be done. "Son blog yazımın başlığını … yap", "bağla", "move", "thank" hold none of the stems (#21846).

Related: workspace-ai-step-size.md
