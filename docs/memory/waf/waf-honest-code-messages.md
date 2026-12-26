---
name: waf-honest-code-messages
description: How the 10-point firewall rules tell a message about code, a path, a map or a pasted e-mail from an attack, and which texts stay refused because the text alone cannot tell (#21202)
---

## Which honest messages about code pass the firewall, and which stay refused?
- The rules ask for the attack's own surroundings (what stands before and after the sign), so a sentence that only names a command, a path or a header passes. A text that is the same as an attack (a UNION SELECT query, a script tag) stays refused.
