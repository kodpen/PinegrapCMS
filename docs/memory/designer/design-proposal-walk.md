---
name: design-proposal-walk
description: A design proposal tried on a sandbox before 2026.11.0, editor, Workspace card and MCP client, and what it fixed; {path} addresses in the check after a proposal
module: designer_ai_check
---

## Why did the check say a picture that exists "is not there"?
- The check after a proposal (`studio-assistant-check.md`) looked `{path}name.jpg` up as it stands, a name no file has. Every picture and link kept with `{path}` read so, on the card and to the assistant, which was told to mend a good one.
- Now `pg_design_ai_check_address()` fills `{path}` and `{software_directory}`, in any letter case, as the page fills them last (`design-asset-path-placeholders.md`), before the name is looked up. The problem still names the address as written, so a broken one is found in the page by it.

## What was tried on a sandbox and agreed?
- Compare, Apply pressed, Publish, reopened, then the page as a visitor: text, class and style changes, inserted, moved and removed elements, a component, a shared component, a common region, a system widget, pictures, a video, CSS, a whole page, a proposal partly left out. Preview, canvas, reopened page and visitor's page agreed; nothing beside the proposal changed.
- A proposal from an older version of the page, two waiting at once, Undo and Redo after Apply, Dismiss. The Compare road also at 390 px in the dark editor.
- The Workspace card's "Apply to the page", "Undo" and "Dismiss", light at 1,440 px and the first two at 390 px: after Undo the visitor's page is the earlier one, form tokens aside.
- An outside client on `mcp.php`, with an application key and with a sign-in connection (registration, consent, PKCE, token): create, get, list, apply. It is told `applied` with `applied_to` editor or page, `dismissed`, `reverted`, `stale`, and what was left out (`dropped`) or taken away (`removed`). Another application's proposal and a layout change are refused at apply.

## What is met and is no fault of the check?
- An `<iframe>` is taken out of a proposal on purpose (`pg_design_ai_clean_dom()`); its box, such as `ratio`, stays as an empty area. The Studio's card and the Workspace card name what was left out; the Compare window does not.

## Where are the tests?
- `tests/designer_ai_check_test.php`.
