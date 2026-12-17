---
name: claude-connector-form-open
description: Open before the owner submits Claude's connector form (2026-12-11): the partner note on URL pattern, the voice tool against the AI media acknowledgment, the icon, the test account
---

## What is open before the owner submits?
- The form refuses a pattern that takes any domain (`claude-connector-form.md`), so nothing is submitted. Owner (2026-12-17): he asks `mcp-review@anthropic.com` whether a self-hosted product on its customers' own domains can be listed at all (`workflow/decisions-made-product-248.md`). His letter of 2026-12-08 to `directory@anthropic.com` got no answer.
- The acknowledgment on AI-made media: `workspace_messages_voice` (`workspace.messages.voice`, scope `workspace:write`, which the consent screen ticks by default) speaks a text with the site's speech service, an OpenAI-compatible speech model the operator sets up; without one it answers 409 (`workspace/workspace-voice-message-route.md`). No other route makes a picture, a video or a sound with a model (searched 2026-12-11).
- Owner (2026-12-11): the voice tool leaves a connection by sign-in (`workflow/decisions-made-product-210.md`). Step KS5b marks it `'makes_media'` (`api-makes-media.md`): a sign-in connection is offered no tool that makes media, so the acknowledgment is met from the version that carries KS5b.
- A public https address for the icon, the company website, whether the form accepts the short name, and how a reviewer gets the test account: the form has no field, the page says a reviewer asks by e-mail, and `workflow/decisions-made-product-189.md` says never by e-mail.

Related: docs/memory/api/api-makes-media.md, docs/memory/api/claude-connector-form.md, docs/memory/api/claude-connector-form-answers.md, docs/memory/workspace/workspace-voice-message-route.md
