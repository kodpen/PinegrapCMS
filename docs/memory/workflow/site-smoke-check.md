---
name: site-smoke-check
description: Site smoke at the end of tools/check_install.sh: opens the site's pages as a visitor, walks a buyer's path up to the payment (cart, Express Order), fails on a fatal error or the error page
---

## What does the site smoke do?
- After the panel smoke, `tools/check_install.sh` opens every page of the fresh site as a signed out visitor and then walks a buyer's path with a cookie jar, up to the payment and never past it. It fails where the software answers its own error page, a 500 or a fatal error.

Related: docs/memory/workflow/panel-smoke-check.md
