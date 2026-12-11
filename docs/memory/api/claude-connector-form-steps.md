---
name: claude-connector-form-steps
description: Claude's connector form after its first step (seen 2026-12-11): the fields of Content, Listing, Test & launch, Data handling and Compliance, the six acknowledgments, Review and submit
---

## Where is the first step?
- Opening the form and its step Source (the server, the URL options, sign-in): `claude-connector-form-source.md`. Field lengths are in brackets.

## What do Content and Listing ask?
- Content shows the tools found on the server with their annotations; flagged ones are fixed on the server.
- Listing: name (100); short name, the permanent slug (50; lowercase letters, digits, hyphens; labelled optional, yet Review asks for it); one-line description (200); description (2,000); one to five categories.
- Then author name and URL (optional: the company's name and website stand in); icon (optional: the directory shows the favicon of the server's URL, a custom icon URL replaces it in the listing only); documentation; enterprise managed auth documentation (optional); support (a URL or an e-mail address); privacy policy.
- The sixteen categories: Productivity, Communication, Data & Analytics, Development tools, Financial Services, Consumer Health, Health & Life Sciences, Media & Entertainment, Commerce & Shopping, Legal, Sales and marketing, Creative, Nonprofit, Education, Travel, Other.

## What do Test & launch, Data handling and Compliance ask?
- Test & launch: up to three use cases, each a title (100) and an example prompt (500), at least one; prerequisites; both are shown to reviewers only. Read/write capabilities: "Read-only", "Write-only", "Read and write". A box, optional: "I ran every tool through MCP Inspector or as a custom connector in Claude".
- Data handling: API ownership ("The API is ours", "We proxy a partner's API with permission", "Calls a third-party API we do not control": that one usually blocks a listing); personal health data ("Yes", "No", "Other / depends on configuration"); sponsored or promoted content ("Yes", "No", "Other").
- Compliance: company name (filled in from the organization) and website; the primary contact's name and e-mail (filled in from the Claude account), role and an Anthropic contact (both optional); six acknowledgments, all required; additional notes (optional).
- The six: the MCP Directory developer guidelines were read; no transfer of money, cryptocurrency or other financial assets in a user's name; no AI model used to make pictures, video or sound; tool descriptions carry no instructions on the model's behaviour, on other tools or on outside sources of instructions, and no hidden or encoded text; no conversation data collected beyond what the function needs; the public documentation is live by the publication date.
- Review and submit lists every missing field (19 on an empty form) and has the button "Submit for review": "review can take a few weeks and approval is not guaranteed".

Related: docs/memory/api/claude-connector-form-source.md, docs/memory/api/claude-connector-form.md, docs/memory/api/claude-connector-form-answers.md
