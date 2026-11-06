<?php

namespace TearoomOne\DoubleOptIn;

use Kirby\Filesystem\F;

/**
 * Honeypot plus a minimum fill-in time. The render time travels in a
 * signed hidden field, so it works without sessions and on cached pages.
 */
class SpamGuard
{
    public function __construct(protected Config $config)
    {
    }

    public function honeypotName(): string
    {
        return (string)$this->config->get('honeypot', 'website');
    }

    /**
     * Value for the hidden time field, signed with the site secret
     */
    public function stamp(int|null $time = null): string
    {
        $time ??= time();

        return $time . '.' . $this->sign((string)$time);
    }

    /**
     * True if the honeypot was filled; the manage page checks only this,
     * because its link request is sent by the script right after loading
     */
    public function honeypotFilled(array $input): bool
    {
        return trim((string)($input[$this->honeypotName()] ?? '')) !== '';
    }

    /**
     * True if the submission looks like a bot
     */
    public function isSpam(array $input, int|null $now = null): bool
    {
        $now ??= time();

        // Humans leave the honeypot empty
        if (trim((string)($input[$this->honeypotName()] ?? '')) !== '') {
            return true;
        }

        $minSeconds = (int)$this->config->get('minSeconds', 3);

        if ($minSeconds <= 0) {
            return false;
        }

        // The stamp must be ours and old enough
        $stamp = (string)($input['doi_time'] ?? '');

        if (preg_match('/^(\d+)\.([a-f0-9]{64})$/', $stamp, $match) !== 1) {
            return true;
        }

        if (hash_equals($this->sign($match[1]), $match[2]) === false) {
            return true;
        }

        return $now - (int)$match[1] < $minSeconds;
    }

    protected function sign(string $value): string
    {
        return hash_hmac('sha256', 'doi-time:' . $value, $this->secret());
    }

    /**
     * The `secret` option, else a random secret kept in the storage folder
     */
    protected function secret(): string
    {
        $secret = $this->config->get('secret');

        if (is_string($secret) === true && $secret !== '') {
            return $secret;
        }

        $file = $this->config->storageRoot() . '/.secret';

        if (is_file($file) === true && ($stored = trim((string)F::read($file))) !== '') {
            return $stored;
        }

        $secret = bin2hex(random_bytes(32));
        (new PendingStore($this->config->storageRoot()))->prepare();
        F::write($file, $secret);
        @chmod($file, 0600);

        return $secret;
    }
}
