---
name: visitor-without-scripts-hunt
description: Bug hunt of a visitor without cookies or scripts, with a tracker blocker, in an in-app browser, or on a page left open overnight: what was fixed, what read clean, what was left
---

## What does a visitor lose when the browser gives the site less than it expects?
- Being walked: cookies refused, JavaScript off, scripts dropped by a blocker with storage that throws, an in-app browser, a page left open until its session and form token are gone.

Related: docs/memory/platform/visitor-blocks-cookies-hunt.md, docs/memory/core/refused-form-reason.md
