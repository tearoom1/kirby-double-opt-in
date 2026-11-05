<?php

namespace TearoomOne\DoubleOptIn\Providers;

use Kirby\Filesystem\F;
use TearoomOne\DoubleOptIn\Subscriber;

/**
 * Dry run: writes each subscriber as a JSON line to a file instead of
 * calling a service. For development and for testing a form; works in
 * both opt-in modes (`confirmed` tells which one wrote the line).
 */
class LogProvider implements ProviderOptIn
{
    public function __construct(protected string $file)
    {
    }

    public function subscribe(Subscriber $subscriber): void
    {
        $this->write($subscriber, true);
    }

    public function optInProblem(): string|null
    {
        return null;
    }

    public function requestOptIn(Subscriber $subscriber): void
    {
        $this->write($subscriber, false);
    }

    protected function write(Subscriber $subscriber, bool $confirmed): void
    {
        $line = json_encode([
            'time'      => date('c'),
            'confirmed' => $confirmed,
            'email'     => $subscriber->email,
            'groups'    => $subscriber->groups,
            'fields'    => $subscriber->fields,
            'language'  => $subscriber->language,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (F::append($this->file, $line . "\n") === false) {
            throw new ProviderException('Could not write the dry-run log ' . $this->file);
        }
    }
}
