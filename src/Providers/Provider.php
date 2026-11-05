<?php

namespace TearoomOne\DoubleOptIn\Providers;

use TearoomOne\DoubleOptIn\Subscriber;

/**
 * Hands a confirmed subscriber to a newsletter service.
 * Implementations throw a ProviderException when the service refuses.
 */
interface Provider
{
    /**
     * @throws ProviderException
     */
    public function subscribe(Subscriber $subscriber): void;
}
