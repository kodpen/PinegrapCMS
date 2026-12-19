---
name: security-scan-content-hunt
description: Security Scan stored-content rules bug hunt (2026-12-19) - host reading, tag and attribute reading, redirects and scripts the rules missed, what read clean, what is left
module: security_scan_content
---

## What was read?
- The rule side of `includes/fn/security_scan_content.php`: the host reader, the known hosts, the rules, the sightings and the batch reader; `tests/security_content_test.php`.
