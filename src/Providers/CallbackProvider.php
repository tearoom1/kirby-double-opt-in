<?php

namespace TearoomOne\DoubleOptIn\Providers;

use Closure;
use TearoomOne\DoubleOptIn\Subscriber;

/**
 * Runs a closure with the confirmed subscriber, for custom integrations
 * that do not need a class of their own.
 */
class CallbackProvider implements Provider
{
    public function __construct(protected Closure $callback)
    {
    }

    public function subscribe(Subscriber $subscriber): void
    {
        ($this->callback)($subscriber);
    }
}
