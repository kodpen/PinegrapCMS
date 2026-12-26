---
name: assistants-any-model-providers
description: The providers of the plan assistants-any-model: the first round of seven, the second round, what does not fit, and what their own pages said on 2026-12-26 (read, not tried)
---

## Which providers come first?
- First round, run through the test with a real key in AM11: OpenAI (ChatGPT), Google (Gemini), Perplexity, xAI (Grok), Mistral (Le Chat), DeepSeek, Alibaba (Qwen). OpenRouter, Azure OpenAI and "Custom address" stay as they are.
- Second round, rows of the same registry: Moonshot (Kimi), Z.ai (GLM), Cohere, Groq, Together, Meta. Amazon Bedrock only once its page says its chat API calls tools.
- Not a provider: Microsoft Copilot has no model API of its own; its models are reached through Azure OpenAI, and the name "Copilot" typed in a field leads there with that sentence.

## What did their pages say? (read 2026-12-26, not tried)
- OpenAI: the newest models call tools only through the Responses API; the chat API calls tools on older models with reasoning switched off. Each model is tried before it is named as a hint.
- Google: the OpenAI-shaped address calls tools and is still named beta. The free tier may use what is sent and people may read it; the paid one does not.
- Perplexity: the Sonar chat API ended on 2026-09-27; its Agent API (`/orchestrator/v1`) calls tools and refuses the old `functions` field.
- xAI: the address moved to `api.grok.com`; its chat API is marked deprecated, so it may need the Responses translation.
- Alibaba: the address holds the person's own workspace id and its key is bound to a region, so it is typed, like Azure's.
- Mistral and DeepSeek call tools. DeepSeek keeps what is sent in the People's Republic of China.
- Cohere trains on what is sent unless its switch is off. Moonshot and a local Ollama take a picture only as the picture itself, never as an address. Z.ai and Ollama take no forced tool choice; Cohere no parallel tool calls.
- A local server (Ollama, LM Studio, vLLM) calls tools through "Custom address"; an address without `/v1` is not served by Ollama (`workspace/model-assistants-hunt.md`).

## Which assistant apps connect from outside? (read 2026-12-26, for AM10)
- A site's own MCP server with a sign-in can be added in ChatGPT (business plans; the personal plans not confirmed), the Gemini app (personal accounts, one country and one language so far), Perplexity, Mistral's Le Chat, Grok and Claude. Microsoft 365 Copilot takes one only from an administrator of the organisation.
