<?php

namespace TearoomOne\DoubleOptIn;

/**
 * A subscriber as a provider receives it: provider groups, provider
 * field keys, and the time of the confirmation, if the plugin confirmed.
 */
class Subscriber
{
    /**
     * @param array<int, int|string> $groups provider group IDs or names
     * @param array<string, string> $fields provider field key => value
     * @param array<int, string> $lists list keys from the `lists` option
     * @param int|null $confirmedAt when the plugin's double opt-in was confirmed;
     *                              null when the provider confirms itself
     * @param string|null $ip IP address of the confirming request, only with the `proof.ip` option
     */
    public function __construct(
        public readonly string $email,
        public readonly array $groups = [],
        public readonly array $fields = [],
        public readonly string|null $language = null,
        public readonly array $lists = [],
        public readonly int|null $confirmedAt = null,
        public readonly string|null $ip = null
    ) {
    }
}
