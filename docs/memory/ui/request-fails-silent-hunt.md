---
name: request-fails-silent-hunt
description: Bug hunt of background requests that fail while the screen does not say so (2026-12-29): stuck buttons, a state shown but not kept, typed text lost; what was fixed, what read clean, what was left
---

## What does a script do when its request fails?
- It frees the button, puts back the state it had drawn, keeps what was typed and says a translated sentence where that screen says its messages.
