<?php

namespace TearoomOne\DoubleOptIn;

/**
 * The lists visitors can choose from. The form only ever posts list keys,
 * never provider groups, so visitors cannot add themselves to other groups.
 *
 * Option shape:
 * 'lists' => [
 *     'news'   => ['label' => ['de' => 'Neuigkeiten', 'en' => 'News'], 'group' => 1234],
 *     'events' => ['label' => 'Events', 'group' => 'Events', 'checked' => true],
 * ]
 */
class Lists
{
    /** @var array<string, array{label: string|array|null, group: int|string, checked: bool}> */
    protected array $lists = [];

    public function __construct(protected Config $config, protected Texts $texts)
    {
        foreach ((array)$config->get('lists', []) as $key => $list) {
            $key = (string)$key;

            // A plain value is both label and group name
            if (is_array($list) === false) {
                $list = ['label' => (string)$list, 'group' => $list];
            }

            $this->lists[$key] = [
                'label'   => $list['label'] ?? $key,
                'group'   => $list['group'] ?? $key,
                'checked' => (bool)($list['checked'] ?? false),
            ];
        }
    }

    /**
     * @return array<int, string>
     */
    public function keys(): array
    {
        return array_keys($this->lists);
    }

    public function has(string $key): bool
    {
        return isset($this->lists[$key]);
    }

    public function label(string $key, string|null $language = null): string
    {
        return $this->texts->pick($this->lists[$key]['label'] ?? $key, $language) ?? $key;
    }

    public function checked(string $key): bool
    {
        return $this->lists[$key]['checked'] ?? false;
    }

    /**
     * Keeps known keys only, without duplicates
     *
     * @return array<int, string>
     */
    public function filter(array $keys): array
    {
        $keys = array_map('strval', array_filter($keys, 'is_scalar'));

        return array_values(array_unique(array_filter($keys, fn ($key) => $this->has($key))));
    }

    /**
     * @return array<int, int|string>
     */
    public function groups(array $keys): array
    {
        return array_values(array_map(fn ($key) => $this->lists[$key]['group'], $this->filter($keys)));
    }
}
