---
name: mail-refused-recipient
description: A Workspace e-mail to several people that one of them did not get: the line under the card's state, who sees a Bcc address, the one notice, later tries, where it is kept, the API's not_delivered
module: mail, mail_queue
---

## What does a mail read when one of its addresses was refused?
- PR for #23920 (2026.11.0). Before, the card read "Sent by e-mail" and only the Site Log named who did not get it.
- The state stays one word; under it the card says who did not get it and the server's reason, shortened.
