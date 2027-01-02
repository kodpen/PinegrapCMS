---
name: sign-in-applications-hunt
description: Bug hunt of applications connected by sign-in (2027-01-02, #24405): canvas saves covering each other, cut-off pictures, the preset's card sentence, unseen characters in a name; what read clean
---

## What does this hunt cover?
- What an application a person connects by signing in meets since `connected-apps-hunt.md`: the consent screen and its presets, the permission to delete for good, canvas and live pages, mailboxes, uploaded files. Walked on a sandbox with a real registration, sign-in and MCP/REST calls.

## What was fixed?
- A canvas of a Workspace message changed by an application while a person had it open in the Artifact Canvas: the person's "Put the edited picture in its place" covered the application's change, and the other way round. Both are refused now: `agent-canvas-keep-after.md`.
- A PNG, JPEG, GIF or WebP whose bytes stop half way was stored and posted, and opened half empty: `getimagesize()` reads only the first bytes. `pg_image_bytes_cut()` (includes/fn/image.php) finds it; `files.create` and the Workspace file upload of the API answer 422 "The picture was cut off: …". The panel's own uploads are not checked.
- The consent screen said that changes come as an approval card under a preset that ticked no record (the person has no right to them, or the module is off). It falls back to the Workspace sentence: `api-oauth-consent-presets.md`.
- An application's name, address and version kept direction marks and zero-width characters. `pg_oauth_client_text()` (includes/oauth/rules.php) takes them out, for a registered client and a metadata document alike; the joiner inside an emoji stays. Rows stored before keep theirs until the application registers again.

## What read clean?
- Discovery, registration, consent, code exchange and reuse, the verifier, parallel renewals, old tokens, revoking; rights gone or lowered after the consent, the site's ceiling narrowed, the site or the client switched off, two connections of one application.
- Deleting for good with and without its permission; a missing permission answers `insufficient_scope` and names it.
- Mailbox acts; canvas and live page calls; a version without its picture yet answers 409, a missing one 404.
- "Log in as": connecting is refused with `access_denied`.
- A file over the MCP limit, an `.exe` and a text named `.png` are refused with a clear answer.
- The consent screen, Connected applications and Application Access at 1,440 and 390 px, light and dark, English, German and Turkish, with names of 100 letters.

## What is no fault?
- After a person's save in the Workspace the message carries a new file, so the application's list of versions starts at the new one; the earlier pictures are under "Earlier versions" on the card.
- A JPEG without its end mark is refused over the API even when it opens: it cannot be told from a cut one.

Related: docs/memory/api/connected-apps-hunt.md, docs/memory/api/api-oauth-server.md, docs/memory/workspace/workspace-file-edits-hunt.md
