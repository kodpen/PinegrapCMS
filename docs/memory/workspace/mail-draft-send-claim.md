---
name: mail-draft-send-claim
description: Workspace e-mail draft Send claims the draft first (conditional UPDATE on sent_at, 300 s stale), so two Sends at once never mail the customer twice; release on failure and at shutdown
---

## How is a draft sent only once?
- Send claims the draft first: one conditional `UPDATE … SET sent_at = now WHERE id … AND send_state = 'draft' AND (sent_at = 0 OR sent_at <= now - 300)`; only the request whose UPDATE changed one row goes on (`ws_mail_draft_claim()` in `mail_drafts.php`). The other gets "This draft was already sent or deleted." (the panel) or 404 (the API).
- Why `sent_at`: a draft never uses it (0 until a mail leaves), and the state stays `draft`, so every reader that leaves drafts out still does. No schema change.
- The panel's answer and New e-mail claim through `ws_mail_draft_send_claim()`; `POST /workspace/mail/drafts/{id}/send` claims after its reach and box checks. Send later and Undo send go through the same Send, so the same claim.
- The claim is given back (`sent_at` 0 again, only while it is still this claim) when `ws_mail_send()` refuses (SMTP limits, box gone, addresses), and by a shutdown function on any other end: an API refusal, a PHP fatal error, a timeout. Once the mail is stored the draft is deleted and the release changes nothing.
- A request killed outright leaves the claim; it counts as free after `ws_mail_draft_claim_after()` (300 s, past any send request's run, `ws_mail_draft_claim_free()`).
- Fixed: two people (or two tabs) pressing Send on one reply draft at the same moment both passed the old read-only check, and the customer got the mail twice.
- Test: `tests/workspace_mail_draft_send_claim_test.php`.
