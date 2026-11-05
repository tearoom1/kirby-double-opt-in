<?php

namespace TearoomOne\DoubleOptIn;

/**
 * A confirmed subscriber as a provider receives it:
 * provider groups and provider field keys.
 */
class Subscriber
{
    /**
     * @param array<int, int|string> $groups provider group IDs or names
     * @param array<string, string> $fields provider field key => value
     */
    public function __construct(
        public readonly string $email,
        public readonly array $groups = [],
        public readonly array $fields = [],
        public readonly string|null $language = null
    ) {
    }
}
