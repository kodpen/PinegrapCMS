---
name: mail-header-addresses-whole
description: List-Unsubscribe, In-Reply-To and References leave as plain addresses, folded only between two of them and never as encoded words, by PHP mail() and by SMTP (#21040)
module: mail
---

## Why did mail programs offer no unsubscribe button?
- PHPMailer turns a custom header longer than its line limit into encoded words. By PHP `mail()`, the default way, the limit is 63 characters, so `List-Unsubscribe` was always encoded and no program could read an address in it.
