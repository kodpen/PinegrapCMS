---
name: studio-assistant-looks-back
description: In the Studio an assistant reads the page with its own changes (read_page), runs check_design on it and mends what is found in the same request, within two rounds; the work list's lines
---

## What does an assistant see of its own change in the Studio?
- `read_page` gives the page with the operations of the request, and `check_design` the findings of the server's check on that tree, before it answers.
