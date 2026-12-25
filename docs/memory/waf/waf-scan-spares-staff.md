---
name: waf-scan-spares-staff
description: Whom the firewall's content scan and global limit spare - staff (waf_user_is_staff()), not every signed-in person.
---

## Whom do the content scan and the global limit spare?
- Staff (`waf_user_is_staff()`), like the sensitive limit and the ceiling on open requests. A signed-in person who is not staff is treated as a visitor.
