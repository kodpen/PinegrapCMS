---
name: model-provider-terms
description: What each model provider does with what is sent to it (training, how long it is kept, where), with the day its page was read
---

## Where is it shown?
- On an assistant's card and on the provider's page on Connections: `ws_model_providers()` `terms` and `terms_url`. No channel screen shows it.

## What does each one do? (read 2026-12-26 unless a day is given)
- Alibaba Cloud: no training; stores what the calls produce; the region of the address.
- Anthropic (2026-11-12): no training unless allowed; deleted within 30 days.
- Azure OpenAI (2026-11-08): no training; the region of the resource.
- DeepSeek: stored in the People's Republic of China; may be used to improve and train.
- Google Gemini: the free tier may be used to improve products and be read by people; the paid one not.
- Mistral: free mode may train; opting out is possible there and on pay-as-you-go. "On a paid plan it does not unless you allow it" could not be confirmed and left the card.
- OpenAI: no training unless opted in; abuse log up to 30 days.
- OpenRouter (2026-11-08): keeps no prompts unless opted in; passes them to the model's provider.
- Perplexity: no training; passes to the model's provider, whose terms apply too; keeping nothing needs a written agreement.
- xAI: no training unless allowed; deleted after 30 days; no region promised by the general address. Its legal page could not be read, its security page could.
