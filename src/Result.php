<?php

namespace TearoomOne\DoubleOptIn;

/**
 * Outcome of a signup or confirmation, as routes and actions report it.
 *
 * Signup states: sent, invalid, failed
 * Confirmation states: confirmed, already (confirmed before), expired, failed
 * Manage states: manage-sent, saved, unsubscribed, manage-expired, failed, invalid
 * Spam is reported as `sent` (or `manage-sent`), so bots learn nothing.
 */
class Result
{
    /**
     * @param array<string, string> $errors field name => message
     */
    public function __construct(
        public readonly string $state,
        public readonly array $errors = [],
        public readonly string|null $returnUrl = null,
        public readonly string|null $language = null,
        public readonly string|null $anchor = null,
        public readonly string|null $email = null
    ) {
    }

    public function ok(): bool
    {
        return in_array($this->state, ['sent', 'confirmed', 'already', 'manage-sent', 'saved', 'unsubscribed'], true);
    }

    public function toArray(): array
    {
        return [
            'ok'     => $this->ok(),
            'state'  => $this->state,
            'errors' => $this->errors,
        ];
    }
}
