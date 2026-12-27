---
name: workspace-flows-assist-memory
description: Which memory a flow's assistant box, a scheduled job and the daily digest read: the box's Memory choice, the channel shared with a guest, read_memory in a job, what a job may not write
---

## What does each choice of Memory on the box give a job?
- No memory: none. General: the general memory and the memory of the channel the job reports to, from the one builder (`assistant-memory-digest.md`). Chosen, One and Tag: those records, whole. The box's own working notes come last with every choice while "Keep working notes" is on (`workspace-flows-assist-notes.md`).
- Never a person's own memory: others read what a job writes.

## What does a job in a channel shared with a guest read?
- That channel's own records alone, whatever the box says. It is decided as each request of the job starts and again at each read, by `ws_memory_guests_read()`, so a channel shared after the flow was made counts.

## May a job write the general memory?
- No: it has no tool for it, its working notes go to its report channel, and a call with the job's token reaches no memory route.
