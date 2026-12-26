---
name: flow-job-same-abilities
description: Plan (owner 2026-12-25): the assistant of a flow's "Complete with an assistant" box gets what an assistant window has: canvas, pictures, photos, 3D, documents, page design; steps FJ1-FJ9
priority: 7
---

## What is asked?
- Owner (2026-12-25): "akışta çalışan asistan da artifact canvas ve diğer tüm özelliklere erişebilmeli. sayfa tasarımları vs. dahil ayrıca 3d ve görsel seçme dahil olmak üzere artifact canvastaki tüm özellikler. neden önemli? günlük görevler ile blog makalesi veya ürün ekletme düzenletme gibi işlemlerde ihtiyacı olacak".
- Today a job has six tools: answer, fail, search_records, read_record, propose_change, ask_question (`ws_assist_job_tools()`, `workspace/workspace-flows-assist-jobs.md`). So a daily flow cannot give a post or a product its picture.
- The assistant is one (`workspace/assistant-windows-list.md`): a job becomes a seventh kind, `job`, in `ws_assistant_window_kinds()`, and what it lacks is a row with its reason there.

## What holds for every step?
- Nobody sits at a job. What it makes is a file or a proposal under its work card; nothing is public until a change is applied by the box's areas (`workspace/workspace-flows-assist-areas.md`). No press of a person is ever stood in for.
- Every tool asks `ws_assist_gate()` first, in the name of the person the flow runs for; a refusal answers the model and is logged, as today.
- New tools come through `load_tools` by the job's words (`workspace/workspace-ai-step-size.md`): the first step of a job stays as small as it is.
- A made thing costs what it costs in a window: the site's day (`allowance`), the job's token budget, and the box's own "Made things a run".
- A card under the work card is the one the windows draw.
- Both assistants and a model assistant; Claude's half is FJ7. No schema: settings live in the step's `config`, files in Files, proposals in `ws_ai_changes`.
- A step removes from the windows' list the row it closes, in the same PR.

## How are the screens put together?
- Permissions tab of the box: two new area rows under "Files", copied from the rows above them. "Pictures and designs" (levels Off, Makes) and "Page design" (Off, Reads, Proposes, Applies). "Reads only" leaves both off; "Content editor" has Makes and Proposes; "Full access" Makes and the site's ceiling. A box saved before keeps what its preset now means.
- Job tab: under the report channel a folder row "Save what it makes in" (the folder picker of Files; empty = the report channel's folder) and a number "Made things a run", 5, 1 to 20, with the small line "Pictures, designs, 3D drawings and documents count; a photo chosen from the free library does not."
- Work card: a part "Made" above the proposals, one small card a thing (thumbnail, name, kind, "Open in Artifact Canvas" or "Open"), by the reader's own right on the file; a proposal that uses a made picture shows it in its row, before and after.

## Which steps are there? (claim as `[plan:flow-job-same-abilities] FJ1 — …`)
The plan's holder marks lines `free`; a line without the word waits. What each builds: `flow-job-same-abilities-steps.md`.
- FJ1 (M) `free` The kind `job` in the windows' list; the reading abilities.
- FJ2 (M) after FJ1: the area "Pictures and designs", the folder and the limit; photos, a picture, a canvas design; the part "Made".
- FJ3 (S) after FJ2: a made picture or a chosen photo inside a proposal.
- FJ4 (S) after FJ2 and TH6: 3D drawings.
- FJ5 (M) after FJ2 and AW3b: the area "Page design"; a page's content and design, a live page.
- FJ6 (S) after FJ3: a document, a drafted post, a task, a scheduled action, one change for many records.
- FJ7 (M) after FJ5: Claude as the job's assistant does the same.
- FJ8 (S) after FJ6: the ready flows that write a post or add a product use it; Pinegrap AI's catalogue says what a job can make.
- FJ9 (S) after all, by the architect: topic files written, this plan deleted.

Related: docs/memory/plans/assistant-windows-same-tools.md, docs/memory/plans/canvas-3d-drawings.md
