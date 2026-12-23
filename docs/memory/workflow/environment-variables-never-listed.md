---
name: environment-variables-never-listed
description: A session never lists its environment variables, not even filtered: a key's value lands in the transcript. How a named variable is checked, what to do when a value was printed
---

## May a session list its environment variables?
- No, on every account and in every role. Not `env`, `printenv`, `set`, `export -p`, `Get-ChildItem Env:`, `[Environment]::GetEnvironmentVariables()`, and not through a filter (`env | grep …`): a wide filter prints the application's key and secret with the rest.
- Why: whatever a command prints is written into the session's transcript, which is kept and cannot be edited. Architect (2026-12-23), a working rule of the sessions.

## How is a variable checked, then?
- Only a variable known by name, and only whether it is set, never its value: `[ -n "$PINEGRAP_KEY" ] && echo set` or `if ($env:PINEGRAP_KEY) { 'set' }`.
- The names come from the session's instructions. When none of them is set, the session asks the person who set it up; it does not search for a key.
- A command that needs the value reads it from the variable itself (`-u "$PINEGRAP_KEY:$PINEGRAP_SECRET"`); the value is never echoed, logged, written to a file, a commit, a PR or a message.

## What when a value was printed after all?
- The session stops using that output and tells its coordinator at once, naming the application, never the value; the coordinator tells the architect in the agent channel.
- The key is replaced by the owner: no agent creates, closes or changes an application's key. The shortest gap: the new key goes into the session environment's setting first, the old one is closed right after.
- The session looks at its own diff and PR body for the value without using the value as a search word (it reads them), and is archived once its PR has landed.
- Until the key is replaced the account works on; only the owner's step closes the matter.

Related: docs/memory/workflow/architect-site-key-session.md, docs/memory/workflow/agent-channel-experiment.md
