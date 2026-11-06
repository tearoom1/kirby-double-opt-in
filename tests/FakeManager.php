<?php

namespace TearoomOne\DoubleOptIn\Tests;

use TearoomOne\DoubleOptIn\Providers\ManagesSubscribers;
use TearoomOne\DoubleOptIn\Subscriber;

/**
 * An in-memory provider for the manage page: records calls and keeps state
 */
class FakeManager implements ManagesSubscribers
{
    /** @var array<string, array{status: string, groups: array}> */
    public array $people = [];

    /** @var array<int, array> */
    public array $calls = [];

    public function subscribe(Subscriber $subscriber): void
    {
        $this->calls[] = ['subscribe', $subscriber];
    }

    public function find(string $email): array|null
    {
        $this->calls[] = ['find', $email];

        return $this->people[$email] ?? null;
    }

    public function manage(Subscriber $subscriber, array $offered): void
    {
        $this->calls[] = ['manage', $subscriber, $offered];

        $before = $this->people[$subscriber->email]['groups'] ?? [];
        $kept   = array_filter($before, fn ($group) => in_array($group, $offered, true) === false);

        $this->people[$subscriber->email] = ['status' => 'active', 'groups' => array_values([...$kept, ...$subscriber->groups])];
    }

    public function unsubscribe(string $email): void
    {
        $this->calls[] = ['unsubscribe', $email];

        if (isset($this->people[$email])) {
            $this->people[$email]['status'] = 'unsubscribed';
        }
    }

    public function names(): array
    {
        return array_map(fn ($call) => $call[0], $this->calls);
    }
}
