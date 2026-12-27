---
name: assistant-give-up-explanation
description: An assistant's explanation of why it gave a request up (fail) reaches the person whole; only the column ws_ai_requests.error is cut, at a word's end (#21929)
---

## How long may an assistant's explanation of a fail be?
- As long as an ordinary answer. Only `ws_ai_requests.error` (`varchar(255)`) holds a shortened copy, cut at a word's end with "…".
