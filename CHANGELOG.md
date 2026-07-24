# Changelog

All notable changes to `laravel-llm-failover` are documented in this file.

## Unreleased

## 2.0.0 - 2026-07-24

### Added

- **Real provider failover**: a configurable chain (`LLM_FAILOVER_CHAIN=gemini,openai,anthropic`) walked by the new `FailoverGateway`. Resolving `LlmDriverInterface` or calling `Llm::send()` automatically tries the next provider after rate limits, outages, timeouts, refusals, and empty responses.
- **OpenAI driver** for the Chat Completions API with the normalized response schema.
- **Anthropic Claude driver** for the Messages API, including `529` overload handling, `stop_reason: refusal`, text-block extraction, and first-message normalization.
- **`LlmManager`** built on Laravel's `Manager`, allowing custom drivers to be registered through `Llm::extend()` and used in the failover chain.
- **`Llm` facade** with a package-discovery alias.
- **Typed exceptions**: `LlmFailoverException`, `MissingApiKeyException`, `ProviderRequestException`, and `UnsupportedDriverException`.
- Configurable request timeout, connection timeout, retry count, and retry delay globally and per driver.
- An explicit Guzzle HTTP client dependency at the security-fixed `7.15.1` minimum.
- Configurable fallback reply and fallback logging.
- `driver` and provider-reported cached input tokens in the normalized response.
- A stable Eloquent `HasChronologicalHistory` builder with custom order-column support.
- Laravel 13 and PHP 8.5 coverage in addition to Laravel 10-12 and PHP 8.2+.
- Level-8 PHPStan analysis and a `composer check` command.
- PHPUnit/Testbench coverage for drivers, gateway, manager, trait, provider, and Postman drift.
- A Postman collection with base URL/model variables, placeholder-key guards, and provider-specific response assertions.
- GitHub Actions coverage for the supported PHP/Laravel combinations, Composer validation, static analysis, tests, and dependency auditing.
- `LICENSE.md`, `CHANGELOG.md`, `.gitignore`, and package export rules.

### Fixed

- Gemini `429`/`503` handling now reaches the graceful-fallback branch after retries instead of being mislabeled as a network error.
- Gemini API keys are sent through `x-goog-api-key` instead of URL query parameters.
- Retry handling covers `408`, `429`, and every `5xx`, matching the documented behavior.
- Laravel HTTP retry configuration no longer relies on version-sensitive named arguments.
- Non-retryable `400` responses are not retried.
- Conversation history is validated before API-key lookup, so invalid caller input cannot be hidden by a misconfigured failover chain.
- `HasChronologicalHistory` correctly distinguishes `role` from `direction`, preserves relation constraints, respects custom primary keys, and uses the primary key as a deterministic tie-breaker.
- `HasChronologicalHistory` now overrides pre-existing relation ordering so its newest-message limit and chronological output remain correct.
- Multiple Gemini and Anthropic text blocks are combined while non-text blocks are ignored.
- OpenAI refusal responses now trigger graceful failover.
- Empty and malformed conversation histories throw `InvalidArgumentException` before an HTTP request.
- Exhausted gateway responses set `driver` to `null`, matching the response contract.
- Raw provider bodies remain available through `ProviderRequestException::responseBody()` but are excluded from normal exception, fallback, and log messages.
- Gemini and OpenAI temperatures can be omitted with `*_TEMPERATURE=null` for models that reject sampling parameters.
- The Postman Gemini request uses header authentication and the OpenAI request uses `max_completion_tokens`, matching the PHP drivers.
- Guzzle is now a direct production dependency, preventing missing HTTP/PSR-7 classes on Laravel versions that do not install it transitively.
- The Composer PHP constraint now matches the documented PHP 8.2 minimum.

### Changed

- `README.md`, `Expected_Response_Schema.md`, and `POSTMAN_COLLECTION.md` now document verified behavior, direct-versus-gateway errors, limitations, security, current model defaults, quality checks, and manual testing.
- Provider names in failover chains are trimmed, normalized to lowercase, and deduplicated.

## 1.0.0

- Initial release: Gemini driver, config publishing, and `HasChronologicalHistory`.
