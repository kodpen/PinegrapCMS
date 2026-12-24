---
name: form-token-of-the-session
description: A classic form sent back with its typed values carries the session's present form token, never the one it was sent with: where liveform holds the rule and what still counts as "this form was sent"
---

## Which token does a form sent back with its values carry?
- The session's present one, always. `liveform` never keeps the value of `token` with the typed values and never fills it in from them.
