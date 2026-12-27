---
name: assistant-change-tool-whatever-the-verb
description: Pinegrap AI is given the tools that write whatever verb a request uses; the wording of a request never decides whether the assistant can do the job
---

## When does a request take the tools that propose a change?
- By what kind of sentence it is, not by a list of verbs: a request that is not plainly a question takes them.
- An answer that says there is no tool for a change, while the tools that write were never loaded, is not given to the person.
