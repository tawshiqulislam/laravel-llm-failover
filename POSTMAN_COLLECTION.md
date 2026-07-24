# Postman collection

The collection at [postman/laravel-llm-failover.postman_collection.json](postman/laravel-llm-failover.postman_collection.json) contains direct requests for:

- Gemini `generateContent`
- OpenAI Chat Completions
- Anthropic Messages

This package is a Laravel library and does not expose HTTP routes. The collection therefore checks provider credentials, request payloads, and response formats; it does not instantiate Laravel or exercise the PHP failover gateway.

## Use in Postman

1. Import the collection JSON.
2. Open the collection's **Variables** tab.
3. Set the current value for the API key you want to test:
   - `GEMINI_API_KEY`
   - `OPENAI_API_KEY`
   - `ANTHROPIC_API_KEY`
4. Optionally change the corresponding model or base URL variable.
5. Save the collection and send the matching request, or run the collection.

Each request has:

- a pre-request script that rejects missing/placeholder credentials before sending;
- the same authentication header and core JSON body used by its PHP driver;
- an HTTP success assertion;
- a provider-specific assertion that non-empty text was returned.

The Gemini key is sent through `x-goog-api-key`, not the URL. This matches the package and keeps the key out of URL logs.

## Use with Newman

If [Newman](https://learning.postman.com/docs/collections/using-newman-cli/installing-running-newman/) is installed:

```bash
newman run postman/laravel-llm-failover.postman_collection.json \
  --env-var GEMINI_API_KEY=your_key \
  --env-var OPENAI_API_KEY=your_key \
  --env-var ANTHROPIC_API_KEY=your_key
```

You may run a single request when only one provider key is available:

```bash
newman run postman/laravel-llm-failover.postman_collection.json \
  --folder "Gemini - Generate Content" \
  --env-var GEMINI_API_KEY=your_key
```

## Security and cost

- Never save a real key as the collection's shared initial value.
- Do not commit exported Postman environments containing secrets.
- These requests call provider APIs directly and may incur normal usage charges.
- Use `composer test` to test the PHP drivers without keys, network access, or provider charges.

The PHPUnit suite also checks the collection JSON for driver/collection drift, and the collection has been executed with Newman against local contract-checking mocks.
