<?php

namespace TearoomOne\DoubleOptIn\Providers;

use Kirby\Filesystem\F;
use TearoomOne\DoubleOptIn\Subscriber;

/**
 * Dry run: writes each confirmed subscriber as a JSON line to a file
 * instead of calling a service. For development and for testing a form.
 */
class LogProvider implements Provider
{
    public function __construct(protected string $file)
    {
    }

    public function subscribe(Subscriber $subscriber): void
    {
        $line = json_encode([
            'time'     => date('c'),
            'email'    => $subscriber->email,
            'groups'   => $subscriber->groups,
            'fields'   => $subscriber->fields,
            'language' => $subscriber->language,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (F::append($this->file, $line . "\n") === false) {
            throw new ProviderException('Could not write the dry-run log ' . $this->file);
        }
    }
}
