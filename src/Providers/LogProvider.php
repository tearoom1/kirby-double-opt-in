<?php

namespace TearoomOne\DoubleOptIn\Providers;

use Kirby\Filesystem\F;
use TearoomOne\DoubleOptIn\Subscriber;

/**
 * Dry run: writes each subscriber as a JSON line to a file instead of
 * calling a service. For development and for testing a form; works in
 * both opt-in modes (`confirmed` tells which one wrote the line). It also
 * keeps a small state file, so the manage page can be tried out.
 */
class LogProvider implements ProviderOptIn, ManagesSubscribers
{
    public function __construct(protected string $file)
    {
    }

    public function subscribe(Subscriber $subscriber): void
    {
        $this->write('subscribe', $subscriber, true);
        $this->remember($subscriber->email, 'active', $subscriber->groups, []);
    }

    public function optInProblem(): string|null
    {
        return null;
    }

    public function requestOptIn(Subscriber $subscriber): void
    {
        $this->write('requestOptIn', $subscriber, false);
    }

    public function find(string $email): array|null
    {
        return $this->state()[mb_strtolower($email)] ?? null;
    }

    public function manage(Subscriber $subscriber, array $offered): void
    {
        $this->write('manage', $subscriber, true);
        $this->remember($subscriber->email, 'active', $subscriber->groups, $offered);
    }

    public function unsubscribe(string $email): void
    {
        $this->append(['time' => date('c'), 'action' => 'unsubscribe', 'email' => $email]);

        $state = $this->state();
        $key   = mb_strtolower($email);

        if (isset($state[$key]) === true) {
            $state[$key]['status'] = 'unsubscribed';
            $this->save($state);
        }
    }

    protected function write(string $action, Subscriber $subscriber, bool $confirmed): void
    {
        $this->append([
            'time'      => date('c'),
            'action'    => $action,
            'confirmed' => $confirmed,
            'email'     => $subscriber->email,
            'groups'    => $subscriber->groups,
            'fields'    => $subscriber->fields,
            'language'  => $subscriber->language,
        ]);
    }

    protected function append(array $line): void
    {
        if (F::append($this->file, json_encode($line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n") === false) {
            throw new ProviderException('Could not write the dry-run log ' . $this->file);
        }
    }

    /**
     * Groups in `$offered` that were not chosen are removed, all others stay
     */
    protected function remember(string $email, string $status, array $groups, array $offered): void
    {
        $state  = $this->state();
        $key    = mb_strtolower($email);
        $before = $state[$key]['groups'] ?? [];
        $kept   = array_filter($before, fn ($group) => in_array($group, $offered, true) === false);

        $state[$key] = [
            'status' => $status,
            'groups' => array_values(array_unique([...$kept, ...$groups], SORT_REGULAR)),
        ];

        $this->save($state);
    }

    protected function state(): array
    {
        $file = $this->stateFile();

        return is_file($file) ? (json_decode((string)F::read($file), true) ?: []) : [];
    }

    protected function save(array $state): void
    {
        F::write($this->stateFile(), json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    protected function stateFile(): string
    {
        return preg_replace('/\.log$/', '', $this->file) . '-subscribers.json';
    }
}
