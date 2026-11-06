<?php

namespace TearoomOne\DoubleOptIn\Providers;

use TearoomOne\DoubleOptIn\Subscriber;

/**
 * A provider that can read and change one subscriber's lists, for the
 * "manage subscription" page. Optional: without it the page reports a
 * setup problem.
 */
interface ManagesSubscribers extends Provider
{
    /**
     * The subscriber's status and groups, or null if the address is unknown.
     * Must never create a subscriber.
     *
     * @return array{status: string|null, groups: array<int, int|string>}|null groups as IDs and names
     * @throws ProviderException
     */
    public function find(string $email): array|null;

    /**
     * Sets the offered groups to the subscriber's choice and keeps all other
     * groups and stored fields. Creates an unknown address. Reactivates an
     * unsubscribed one when `confirmedAt` is set and groups were chosen.
     *
     * @param array<int, int|string> $offered groups of the lists shown on the page
     * @throws ProviderException
     */
    public function manage(Subscriber $subscriber, array $offered): void;

    /**
     * Unsubscribes from everything; an unknown address is left alone
     *
     * @throws ProviderException
     */
    public function unsubscribe(string $email): void;
}
