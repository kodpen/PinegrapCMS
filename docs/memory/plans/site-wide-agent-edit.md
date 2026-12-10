---
name: site-wide-agent-edit
description: Plan (owner 2026-12-10): one instruction to the designer's Assistant for the whole site: the agent finds every place, proposes a change per page, a person approves; steps SW1-SW5
priority: 6
---

## What is asked?
- Owner (2026-12-10, said to the architect directly): "tasarımcıda mevcut sayfayı ajana düzelttirmek var ancak tüm siteyi düzelttirmek ve örneğin "hakkında bilgilerini düzenle" diyip hem ana sayfa hakkında kartını hemde hakkında sayfasını düzelttirme yok. bunuda planla ekleyelim, yine onaya tabi olur."

## What is there already?
- The designer's "Assistant" (`includes/designer_ai.php`, `assets/js/designer_ai.js`): a full designer asks Claude or Pinegrap AI about the open page; the agent reads it as HTML with `data-pg` ids and answers with operations that become one proposal (`design_proposals`, with `request_id` and `page_id`); a person applies it on the canvas or onto the saved page, and takes it back (`api/agent-guide-designer.md`).
- Words across pages are found by the panel's Find and Replace and the editor's Ctrl+F "All pages" (`includes/fn/tree_search.php`: `pg_tree_search_texts()`), by exact letters only (`designer/designer-find-replace-scopes.md`).
- Missing: a request that is not tied to the open page; a way for the agent to find where a topic is written; several pages' proposals reviewed as one set; a shared component as something a proposal may change (today a `<pg-keep>` part).
- No schema: a set is the proposals of one request. A step that finds it needs a table or a column stops and asks the architect.

## Which steps?
Each waits for the one before it: they share `includes/designer_ai.php`.

- SW1 (M) A request for the whole site, and the tools the agent finds places with.

- SW2 (M) One answer makes a proposal for each page it changes: the set.

- SW3 (M) The Assistant panel: "The whole site", and the set's review.

- SW4 (M) A shared component as a place a proposal changes.

- SW5 (S) The same over the API and MCP; the memory of the Assistant.

What each changes: `site-wide-agent-edit-steps.md`.

## What waits for the owner?
- Nothing. His word binds every step: a change of a set reaches the site only when a person applies it. The self-apply of `plans/agent-page-words.md` (PW3) never covers a proposal that belongs to a set.

## What is not built?
- Pages that are not visual designs (page regions of older pages): the flow box "Complete with an assistant" changes their words (`workspace/workspace-flows-assist-page-text.md`).
- Site Settings › General › Organization: the designer binds no text to those fields, so a fact written on five pages is five changes. A binding is a designer feature of its own.
- Asking from a Workspace channel, and a set started by a flow: after this plan, if he asks.

## Close-out
- The architect deletes this file and its steps file once the steps have landed and checks `designer/` (the Assistant's files) and `api/agent-guide-designer.md` against them.
