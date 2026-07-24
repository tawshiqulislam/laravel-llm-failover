# Expected Response Schema

Every bundled driver, custom driver, and the failover gateway must return this array shape:

```php
[
    'reply' => 'Generated response',
    'is_fallback' => false,
    'error' => null,
    'usage' => [
        'input_tokens' => 124,
        'output_tokens' => 45,
        'cached_input_tokens' => 0,
    ],
    'model' => 'gemini-2.5-flash',
    'driver' => 'gemini',
]
```

## Fields

| Field | Type | Description |
|---|---|---|
| `reply` | `string` | Provider text or the configured graceful fallback reply. |
| `is_fallback` | `bool` | Whether `reply` is a fallback instead of provider-generated text. |
| `error` | `string\|null` | `null` on success; otherwise a safe failure description. |
| `usage` | `array` | Normalized token-usage values. |
| `usage.input_tokens` | `int` | Prompt/input tokens reported by the successful provider. |
| `usage.output_tokens` | `int` | Completion/output tokens reported by the successful provider. |
| `usage.cached_input_tokens` | `int` | Cached prompt tokens reported by the provider. |
| `model` | `string` | Requested or configured model associated with the result. |
| `driver` | `string\|null` | Provider name for a success/direct fallback; `null` when the gateway exhausts its chain. |

Provider mappings for cached input are:

- Gemini: `usageMetadata.cachedContentTokenCount`
- OpenAI: `usage.prompt_tokens_details.cached_tokens`
- Anthropic: `usage.cache_read_input_tokens`

Missing provider usage fields normalize to `0`.

## Successful response

On success:

- `is_fallback` is `false`.
- `error` is `null`.
- `driver` identifies the provider that returned the reply.
- `usage` contains the successful provider's available token counts.

## Direct-driver fallback

A direct driver returns a fallback response after a network failure, exhausted retryable response, empty reply, safety block, or supported refusal:

```php
[
    'reply' => 'Sorry, I am having trouble responding right now. Please try again shortly.',
    'is_fallback' => true,
    'error' => 'Gemini is temporarily unavailable.',
    'usage' => [
        'input_tokens' => 0,
        'output_tokens' => 0,
        'cached_input_tokens' => 0,
    ],
    'model' => 'gemini-2.5-flash',
    'driver' => 'gemini',
]
```

## Exhausted failover chain

The gateway does not surface an intermediate fallback. It tries the next configured provider. If every provider fails, it returns:

```php
[
    'reply' => 'Sorry, I am having trouble responding right now. Please try again shortly.',
    'is_fallback' => true,
    'error' => 'All providers in the failover chain failed. gemini: ...; openai: ...',
    'usage' => [
        'input_tokens' => 0,
        'output_tokens' => 0,
        'cached_input_tokens' => 0,
    ],
    'model' => 'gpt-4o-mini',
    'driver' => null,
]
```

`model` is the last fallback result's requested/configured model when one exists; it may be an empty string if every provider failed before returning a result. `driver` is always `null` because no provider produced the reply.

## Conditions that return a fallback

- Connection failure or timeout after retries
- `408` or `429`
- Any `5xx` provider response, including Anthropic `529`
- Empty or safety-blocked text
- OpenAI response with a non-empty `message.refusal`
- Anthropic response with `stop_reason: refusal`

## Conditions that throw

Direct provider calls throw:

| Exception | Condition |
|---|---|
| `MissingApiKeyException` | The selected provider has no configured key. |
| `ProviderRequestException` | The provider returns a non-retryable rejection such as `400`, `401`, `403`, or `404`. |
| `UnsupportedDriverException` | The requested driver is not built in or registered. |
| `InvalidArgumentException` | Conversation history is empty, malformed, or contains no usable text. |

Inside the failover gateway, missing keys and provider rejections skip to the next provider. Unknown drivers and invalid caller history throw immediately. If all otherwise-valid providers fail, the gateway returns the aggregate fallback above.

`ProviderRequestException::responseBody()` provides explicit access to the raw provider body. The normal exception and aggregate fallback messages omit it.

See [README.md](README.md) for installation, configuration, and full usage documentation.
