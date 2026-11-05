<?php

namespace TearoomOne\DoubleOptIn\Providers;

use TearoomOne\DoubleOptIn\Subscriber;

/**
 * A provider whose own double opt-in covers all chosen lists with one
 * confirmation. Only such providers can run with `optIn: 'provider'`.
 */
interface ProviderOptIn extends Provider
{
    /**
     * Why the provider's own double opt-in cannot be used with the current
     * configuration, or null if it can
     */
    public function optInProblem(): string|null;

    /**
     * Hands the subscriber to the provider, which sends its own confirmation
     *
     * @throws ProviderException
     */
    public function requestOptIn(Subscriber $subscriber): void;
}
