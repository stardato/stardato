<?php

declare(strict_types=1);

namespace Omephy;

// Value object for an outbound API call made by ApiClient (Fase 1, v2).
// HTTP error statuses (404, 422, ...) are regular responses, not
// exceptions; only transport-level failures produce status 0 with an
// error message, so pages can degrade gracefully instead of 500-ing.
final class ApiResponse
{
    /** @var array<string, string|list<string>> Lowercase header names. */
    private readonly array $headers;

    /**
     * @param array<string, string|list<string>> $headers Header names in any
     *        case; normalized to lowercase. `set-cookie` may be a list when
     *        the backend sent several cookies.
     */
    public function __construct(
        private readonly int $status,
        array $headers = [],
        private readonly string $body = '',
        private readonly ?string $error = null,
        private readonly ?float $elapsedMs = null,
    ) {
        $this->headers = self::normalizeHeaders($headers);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function ok(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function failed(): bool
    {
        return !$this->ok();
    }

    public function error(): ?string
    {
        return $this->error;
    }

    /**
     * Wall-clock milliseconds spent on this request (including retries),
     * measured by ApiClient. Null when built manually.
     */
    public function elapsedMs(): ?float
    {
        return $this->elapsedMs;
    }

    public function body(): string
    {
        return $this->body;
    }

    /**
     * All response headers with lowercase names, body untouched. A header
     * the transport saw several times (`set-cookie` above all) is kept as
     * a list of values instead of being collapsed to the last one.
     *
     * @return array<string, string|list<string>>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        $value = $this->headers[strtolower(trim($name))] ?? null;

        if (is_array($value)) {
            return $value[0] ?? $default;
        }

        return $value ?? $default;
    }

    /**
     * Every `Set-Cookie` value from this response, verbatim (attributes
     * such as HttpOnly/Secure/SameSite included; never comma-joined, so
     * `Expires=Wed, ...` survives). Values containing CR/LF/NUL are
     * dropped so a hostile backend cannot inject response headers when
     * Application relays them (opt-in `api.forward_set_cookie`).
     *
     * @return list<string>
     */
    public function setCookies(): array
    {
        $raw = $this->headers['set-cookie'] ?? [];
        $values = is_array($raw) ? $raw : [$raw];
        $cookies = [];

        foreach ($values as $value) {
            $cookie = trim((string) $value);
            if ($cookie !== '' && !preg_match('/[\r\n\0]/', $cookie)) {
                $cookies[] = $cookie;
            }
        }

        return $cookies;
    }

    /**
     * @param array<string, string|list<string>> $headers
     * @return array<string, string|list<string>>
     */
    private static function normalizeHeaders(array $headers): array
    {
        $normalized = [];

        foreach ($headers as $name => $value) {
            $key = strtolower(trim((string) $name));
            if ($key === '') {
                continue;
            }

            $values = [];
            foreach (is_array($value) ? $value : [$value] as $single) {
                $single = trim((string) $single);
                if ($single !== '') {
                    $values[] = $single;
                }
            }

            if ($values === []) {
                continue;
            }

            // Repeated headers keep every value, except `set-cookie` is the
            // one that matters: collapse only a single occurrence to string.
            $normalized[$key] = count($values) === 1 ? $values[0] : $values;
        }

        return $normalized;
    }

    /**
     * Decoded JSON body (associative), or null when the body is not JSON.
     */
    public function json(): mixed
    {
        if (trim($this->body) === '') {
            return null;
        }

        $decoded = json_decode($this->body, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $decoded = $this->json();

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Validation errors in the shapes used by Laravel
     * (`{"errors": {"field": ["msg"]}}`) and ASP.NET Core ProblemDetails
     * (same `errors` dictionary), normalized to field => messages.
     *
     * @return array<string, list<string>>
     */
    public function validationErrors(): array
    {
        $errors = $this->data()['errors'] ?? null;

        if (!is_array($errors) || $errors === []) {
            return [];
        }

        // Flat list of messages: {"errors": ["msg", ...]}
        if (array_is_list($errors)) {
            $messages = $this->stringList($errors);

            return $messages === [] ? [] : ['_general' => $messages];
        }

        $result = [];
        foreach ($errors as $field => $messages) {
            $normalized = $this->stringList(is_array($messages) ? $messages : [$messages]);
            if ($normalized !== []) {
                $result[(string) $field] = $normalized;
            }
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    public function validationMessages(): array
    {
        $messages = [];
        foreach ($this->validationErrors() as $fieldMessages) {
            array_push($messages, ...$fieldMessages);
        }

        return $messages;
    }

    public function hasValidationErrors(): bool
    {
        return $this->validationErrors() !== [];
    }

    public function firstValidationError(): ?string
    {
        return $this->validationMessages()[0] ?? null;
    }

    /**
     * Datastar-ready signals mapping a 422 payload onto the client, e.g.
     * `$datastar->patchSignals($response->validationSignals())`.
     *
     * @return array<string, mixed>
     */
    public function validationSignals(string $prefix = 'api'): array
    {
        $data = $this->data();
        $message = $this->firstValidationError()
            ?? (is_string($data['message'] ?? null) ? $data['message'] : null)
            ?? (is_string($data['title'] ?? null) ? $data['title'] : null)
            ?? ($this->error ?? 'The API request failed.');

        return [
            $prefix . 'ErrorMessage' => $message,
            $prefix . 'FieldErrors' => $this->validationErrors(),
            $prefix . 'ValidationErrors' => $this->validationMessages(),
        ];
    }

    /**
     * @return list<string>
     */
    private function stringList(array $values): array
    {
        $result = [];
        foreach ($values as $value) {
            if (is_scalar($value) && (string) $value !== '') {
                $result[] = (string) $value;
            }
        }

        return $result;
    }
}
