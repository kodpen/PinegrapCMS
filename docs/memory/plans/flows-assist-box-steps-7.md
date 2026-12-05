---
name: flows-assist-box-steps-7
description: Plan flows-assist-box, steps AB17 (outside sources: web addresses, MCP server tools), AB18 (working notes, a dismissal as a rule), AB19 ("Try") and AB20 (ready flows and instructions)
---

## What does AB17 build?
- Pictures: `outside`, `record` (the line "Source read"). Read first: `api/api-mcp-client.md`, `workspace/workspace-mcp-servers-api.md`, `flows-assist-box-rules.md`.
- A group "Sources it may look at" on the Job tab. First the line "Site records", "As far as the areas of the Permissions tab".
- "Web addresses · 2 / 10": chips with ×, an add row "https://" and "Add" (`web` [urls], 10 a box). The tool `read_web_address` reads only an address of the list (same host and path prefix), 64 KB at most, through the site's guarded fetch: no private or local address, no redirect out of the list. The note under it says both.
- A switch for each connected MCP server: "MCP: <name>", "3 tools · reading ones only" (`mcp` [server ids]); the job gets the server's tools that its tool rules mark as reading; a writing tool is never given.
- "Web search", "The assistant's own search, if it has one": drawn only for an assistant that offers one (`web_search`).
- Every text read from outside reaches the assistant marked as data; log kind `source_read`.
- Tests: the address match; the fetch's refusals; which tools of a server are given. Sandbox: a job reading a stub address.

## What does AB18 build?
- Pictures: `card-done` (the line "Make your dismissal a rule?" and "Add to memory"), `record` ("Memory read … Working notes (2)"). Read first: `workspace/channel-memory-general.md`.
- Working notes: a memory entry "Working notes · <box name>" of the report channel, made at the first note. The tool `note_for_next_time` (500 characters, 20 notes, the oldest dropped) writes it; every job of the box reads it with its memory. Switch "Keep working notes" under Memory on the Job tab (`notes`, on).
- A dismissed proposal: the assistant is asked once at the job's end for one rule in a sentence; the done card shows it with "Add to memory": the press adds it to the working notes; nothing is written without it.
- Tests: the notes' cap; the rule only by a decider.

## What does AB19 build?
- Picture: `try`. Read first: `workspace/workspace-flows-trial.md`, `-trial-canvas.md`.
- The canvas's "Try" runs the box: a job with `ws_assist_jobs.trial` set, the first 3 records, every tool as in a real run but nothing written: a change is kept as a trial proposal that cannot be applied, a mail or message of later boxes is counted, never sent.
- The panel: "Trial · nothing is written", the cost line before the start (3 records, about how many tokens), "Records found" with the count the filters match, a row for each record in the conditional ("would propose to change 2 paragraphs"), "See the difference", the arrow it would leave by, "Outside its permission in the trial: 0", tokens, time, "Correct the instruction", "Next 3 records".
- A trial job is marked "Trial" in the job record. Tests: no write in a trial; the next three.

## What does AB20 build?
- Pictures: `ready-flows`, `instruction` (the menu), `job`. Read first: `workspace/workspace-flows-quick-setup*.md`, `workspace/workspace-flows-adding.md`.
- "Ready instructions" beside "Add a value" over the instruction: "Update a blog post", "Write the missing translation", "Correct the SEO title and description", "Draft a reply to a comment", "Propose a redirect for an address not found". The chosen text is written into the field; texts in `lang()`, naming no site.
- Eight flow templates with the box in the gallery's group "Ready flows with an assistant", each with its start: "Daily blog upkeep", "Complete missing translations", "Translate and announce a new post", "Weekly SEO correction", "Reply drafts for comments", "Addresses not found", "Refresh product descriptions", "Page review day". A template whose area is not ready on the site is not offered. All start at "Proposes".
- Tests: each template passes the flow's own check.
