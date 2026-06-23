## Publish the Configuration

Publish the package configuration:

```bash
php artisan vendor:publish --tag="llm-failover-config"
```

---

## Configuration

Configure your preferred driver and API credentials in your project's `.env` file.

```env
LLM_DEFAULT_DRIVER=gemini

GEMINI_API_KEY=your-api-key-here
GEMINI_BASE_URL=https://generativelanguage.googleapis.com/v1beta/models
GEMINI_DEFAULT_MODEL=gemini-2.5-flash
GEMINI_MAX_OUTPUT_TOKENS=1000
GEMINI_TEMPERATURE=0.7
```

---

# Usage

## Building Conversation History

Use the `HasChronologicalHistory` trait on your conversation model to build AI-ready chat history in chronological order.

```php
use Illuminate\Database\Eloquent\Model;
use TawshiqulIslam\LlmFailover\Traits\HasChronologicalHistory;

class Conversation extends Model
{
    use HasChronologicalHistory;

    public function messages()
    {
        return $this->hasMany(Message::class);
    }
}
```

Retrieve the most recent conversation history:

```php
$history = $conversation->getChronologicalHistory(
    $conversation->messages(),
    20
);
```

The returned array is already formatted for supported LLM providers.

---

## Dependency Injection

Resolve the configured AI driver through Laravel's service container.

```php
use TawshiqulIslam\LlmFailover\Contracts\LlmDriverInterface;

class ChatResponseService
{
    public function __construct(
        private LlmDriverInterface $aiClient
    ) {}

    public function processReply(
        string $model,
        string $systemPrompt,
        array $history
    ): string {

        $result = $this->aiClient->send(
            $model,
            $systemPrompt,
            $history
        );

        if ($result['is_fallback']) {
            logger()->warning($result['error']);
        }

        return $result['reply'];
    }
}
```

---

# Response Format

Every driver returns the same response structure, allowing your application to work independently of the underlying AI provider.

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
]
```

### Response Fields

| Field | Description |
|-------|-------------|
| `reply` | The AI-generated response or fallback message. |
| `is_fallback` | Indicates whether a fallback response was returned instead of a successful AI response. |
| `error` | Error description when a fallback occurs; otherwise `null`. |
| `usage` | Token usage information reported by the provider. |
| `model` | The model that processed the request. |

---

# Current Features

- Driver-based architecture
- Gemini driver
- Automatic retries
- Network timeout handling
- Graceful fallbacks
- Conversation history builder
- Chronological message ordering
- Consecutive role collapsing for Gemini
- Consistent response format across drivers

---

# Contributing

Contributions are welcome.

Feel free to submit issues or pull requests for:

- Additional AI providers (OpenAI, Anthropic Claude, DeepSeek, Grok, etc.)
- New failover strategies
- Driver improvements
- Performance optimizations
- Documentation enhancements

---

# License

This package is open-sourced software licensed under the MIT License.