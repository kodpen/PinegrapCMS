---
name: workspace-flows-assist-tools-api
description: The job tools of the "Complete with an assistant" box for Claude and app agents: the two routes on the job's token, whose scopes hold, where proposals wait until the answer, what the hand-over says
---

## How does an outside assistant make a picture, a page design or a task in a job?
- `GET /workspace/assist-jobs/{id}/tools` lists the job's tools, a sentence each, and with `?names=` the whole of those named (all of them are some 70 KB); `POST /workspace/assist-jobs/{id}/tools` with `{tool, arguments}` runs one, both with the job's token (`workspace-flows-assist-job-scope.md`). Code: `includes/workspace/assist_tools_api.php`, tests `tests/workspace_assist_tools_api_test.php`.
- The job's own tool runs (`ws_assist_tool_run()`), so its gate, limits, trial and log line are those of Pinegrap AI's job. A new tool of a job reaches Claude with no route of its own.
- Not listed: ending and reading by records, which have their routes, and `view_image`, which shows a picture to a model's own step alone (`ws_assist_tools_api_left_out()`).
- A dry run says whether the job is open and offers the tool, then stops: the tool does not run, so what it would refuse itself is not told.
- A private read (mail, messages, a note) marks the job before it is answered, or is refused: the change comes in another call (`ws_content_rules_job_mark()`).

## With whose rights?
- The person's the flow runs for, and never past the scopes of the application that calls: while the call runs `ws_ai_app()` answers that application (`ws_assist_tools_api_as()`), not Pinegrap AI's. "Content sent to outside assistants" holds as for any reading of the job.
- A canvas or a live page names Claude or the agent as its maker.

- The owner of the application has to reach all that person may, else 403 and no tool in the hand-over: the tools run as the person, so they would hand the owner's assistant more than its owner has (`ws_assist_tools_api_covers()`; of two people with the role User neither is known to see fewer).
- Where the two differ, the area "Workspace" and the files of messages stay shut to these tools: staff read no private channel, task, note or mail of another. The owner must also write in the report channel.
- A job of the Site keeper gives none (403): it is no person's job, and its calls are counted by the keeper's own run.
- What it costs, the rule of today: an administrator's flow with the application of a user gets no tool, not fewer; with two different people Claude opens a task through the changes route alone. The canvas says it under the box as a warning with its reason (`ws_assist_tools_api_warnings()`); the flow may still be published.

## Where do proposals wait?
- In the open request's `ai_state`, as the site's own assistant keeps them between two steps; the answer checks them again and puts them on the card. One that fails the check answers 422 and the request stays open. After `fail`, or with no answer, none comes onto the card. Made things stand at once.
- The changes route stays beside it and writes at once. Both count together against the box's most changes.
- Two calls of one job wait for each other (a lock a job, 503 after 10 seconds).

## What does the hand-over say?
- One line with the tools' names and the two routes, none where the job has no tool; and what an earlier try of the run made (`ws_assist_made_brief()`). An MCP server's agent (`mcp:N`) has no job token and gets none of it.

Related: docs/memory/workspace/workspace-flows-assist-claude.md, docs/memory/workspace/workspace-flows-assist-made.md, docs/memory/workspace/workspace-flows-assist-work.md
