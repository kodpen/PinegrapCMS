---
name: agent-faces
description: How the Workspace draws an agent's or assistant's face: a hexagon, its uploaded picture clipped, else its provider's mark, else the chip; which function names the file, Pinegrap AI's own picture
---

## Who decides which picture stands for an agent in the Workspace?
- The server, through `pg_agent_mark_file()` (`ui/agent-marks-files.md`); JavaScript draws the address it is given.
