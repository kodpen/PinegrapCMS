---
name: mcp-form-posting-steps-3
description: Plan mcp-form-posting, FP5 (the reply route for a person's connection under forms:reply), FP6 (the blog_post prompt and the forms guide carry the whole road), FP7 (close-out, the live trial's list)
---

## Where is the plan?
- `mcp-form-posting.md`; FP1 to FP4: `-steps.md`, `-steps-2.md`; the reply today: `ui/submitted-form-reply-card.md`, `data/form-reply-rules.md`.

## FP5: why may the API send a reply?
- The owner asked whether "reply to the form" works from MCP; it does not: the Reply card has no route.
- Architect (2026-11-29): it follows the owner's rule for mail sent by a connection (2026-11-14, `workspace/mail-send-scope.md`): a person's connection may send in that person's name under a scope of its own; an application key never sends. So no new question: the same rule, one more sender.

## FP5: the routes
- `POST /forms/{id}/submissions/{sid}/reply` with `message`, scope `forms:reply` (new, never part of `forms:write`, offered on the consent screen with its own sentence), a person's connection only (`ws_api_person_only()`'s rule; a key is refused with that rule's sentence).
- It calls `pg_form_reply_send()` with the connection's person: the card's e-mail, the card's row, the card's refusals word for word (empty or too long text, no address, a conversation on the site, the mailer's error). The person must be one who sees the card on the screen (`ui/submitted-form-reply-card.md`).
- `dry_run` answers who it would go to (the address masked as the panel masks it) and the subject, and sends nothing.
- `GET /forms/{id}/submissions/{sid}/replies` (`forms:read`): the replies as the card lists them. FormSubmission gains `answered` (bool).
- MCP: `forms_submission_reply`'s guidance says it sends an e-mail to a person outside at once and cannot be taken back, and to rehearse first.
- `data/form-reply-rules.md` is corrected in the same PR: "never through the API" becomes "never through the comments routes; the reply routes are its own", and the guard test (`tests/form_reply_test.php`) sorts the new reader.
- Tests: each refusal; a key refused; the scope alone is not enough without the card's right; the rehearsal sends nothing; the row written only after the mailer took it.

## FP6: the road told to the assistant
- The `blog_post` prompt (`includes/mcp/prompts.php`, `api/mcp-form-guidance.md`) and the forms topic of the guide say the whole road in order: `forms_get`, `forms_fields` (roles, formats, limits), `forms_record_view` (headings, the cover's size, `live_when`); the pictures by `files_create` with `form_id`, the cover with `field`; a rehearsal; the create as a draft unless the person asked to publish; the answer to the person with `preview_url` or `url`, `visible`, and what `removed` lists.
- It also says what not to do: no framework classes in the body, no picture from another host, no `h1` in the body, no publishing on its own.
- The prompt stays offered by the tools it needs (`pg_mcp_prompt_is_offered()`); `forms_record_view` joins its `tools`.
- Tests: `tests/mcp_blog_post_test.php` holds the order and each named tool; the guide's size limits hold (`api/agent-guide-sizes.md`).

## FP7: close-out and the live trial
- Memory: `api/api-form-submission-writes.md`, `api/api-form-facts.md`, `api/mcp-form-guidance.md` brought to what was built; the new files of FP4 and FP5 checked.
- A new `api/mcp-form-posting-trial.md`, the trial no unit test reaches: from Claude Desktop connected to `dev.pinegrap.com`, publish a blog post with a cover, two pictures in the body, a table and two categories; correct its date; reply to a contact form's submission. Each with what must be seen on the site. The architect asks in the agent channel who runs it.
- The PR says in one paragraph what a connected assistant can now do with a form, for the user documentation (`workflow/user-docs-pages.md`).
- Deleted: this plan's four files.

Related: docs/memory/plans/mcp-form-posting.md, docs/memory/plans/mcp-form-posting-steps-2.md
