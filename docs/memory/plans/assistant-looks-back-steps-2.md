---
name: assistant-looks-back-steps-2
description: Steps ALB7-ALB12 of the assistant looks back plan: drafts inside the asker's rights, a page as a visitor meets it, web search through the platform, sources, trimming, side reads
priority: 7
---

Plan: `plans/assistant-looks-back.md`. Functions named here: found in code 2026-12-26, read again before use.

## Which drafts are read today, and which not?
- Read, with the asker's rights (`ws_ai_viewer()`, narrowed by the application's scopes): a draft page and its design, a disabled product, an offer not yet started, the cards of the person's own talk (`read_card`).
- Not read: a pending proposal of the Studio in a later turn (not told, no handle); a post saved as a draft or not yet live (`read_posts` gives live ones only); an unsent record in a list; an editor's change that waits for approval; any page as it is drawn.
- A page's content is read only for a full designer; that stays.

## ALB7, drafts inside the asker's rights?
- A pending proposal of the Studio is told in the talk's next turn with its state and a handle, and `read_card` opens it.
- `read_posts` and the record lists take "drafts too": drafted, scheduled and unsent ones, each marked, only where the asker may edit them.
- A change waiting for approval: read by the editor who made it and by whoever may approve it, marked as waiting. Nobody else, and never as the page's content.
- `read_page` says when the page is a draft.
- In a channel none of these is newly opened: there an assistant reads the drafts it reads today and the cards of its own request.
- The same reads for Claude under the request's routes, which hold to the asker.
- Tried over HTTP as two people of different rights, in a talk and in a channel.

## ALB8, a page as a visitor meets it?
- A tool that gives a page's drawn text, widgets and bound data in place: through `pg_background_render()`, the anonymous visitor's view, text only, 10,000 characters a read. For a page the asker may open, a draft too.
- It answers what a design's tree cannot: an empty list, a widget that draws nothing, a form that is not there.

## ALB9, web search?
- Pinegrap AI's tool `search_web`: the site sends the query alone to the platform and gets titles, addresses and short texts. The request's and the answer's fields are fixed with the platform's developer before the step is given out; nothing is guessed.
- Tied to the licence as 3D drawing is. A site switch "Web search" under the assistants' settings, on where the licence gives it; off, the tool is not offered.
- `read_web_page` reads a found address with the guards the flow's outside sources have (`ws_assist_outside_fetch()`): no private address, text only, 64 KB.
- The work's list shows "Searched the web: the words" and each page read. Eight reads a request.
- The flow's assistant job gets Pinegrap AI in its "Web search" switch (`ws_assist_outside_search_assistants()`). Claude and a model assistant use their own search; the site adds none for them.

## ALB10, sources?
- Under an answer that used the web: "Sources", each a link with its title; what the assistant could not find a source for it says in words.
- A figure about the site comes from the site's records, never from the web; the brief says so.
- A post drafted with web facts carries its sources on the draft's card.

## ALB11, trimming and side reads?
- First measured: which tools' answers fill a request, by kind, on a full site (today every answer is cut at 12,000 characters). Then each large kind is cut by its shape: a list keeps its head and count, a record its asked fields, a page its outline with the asked part whole.
- A side read: reading many records or pages for one question runs in a call of its own, with reading tools only and the asker's rights, and gives back a short summary; the main request keeps the summary, not the records. One at a time, counted in the allowance and the work's list.

## ALB12, the close-out?
- The lasting lines to the Studio's, the canvas's and the talk's memory files, the plan's four files deleted.
