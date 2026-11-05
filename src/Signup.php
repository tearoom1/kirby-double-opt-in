<?php

namespace TearoomOne\DoubleOptIn;

/**
 * A signup as the visitor submitted it: list keys and form field values,
 * before they are mapped to provider groups and provider field keys.
 */
class Signup
{
    /**
     * @param array<int, string> $lists list keys from the `lists` option
     * @param array<string, string> $fields form field name => value
     */
    public function __construct(
        public readonly string $email,
        public readonly array $lists = [],
        public readonly array $fields = [],
        public readonly string|null $language = null,
        public readonly string|null $returnUrl = null,
        public readonly int $createdAt = 0,
        public readonly string|null $anchor = null
    ) {
    }

    public static function fromArray(array $data): static
    {
        return new static(
            email: (string)($data['email'] ?? ''),
            lists: array_values(array_map('strval', (array)($data['lists'] ?? []))),
            fields: array_map('strval', (array)($data['fields'] ?? [])),
            language: isset($data['language']) ? (string)$data['language'] : null,
            returnUrl: isset($data['returnUrl']) ? (string)$data['returnUrl'] : null,
            createdAt: (int)($data['createdAt'] ?? 0),
            anchor: isset($data['anchor']) ? (string)$data['anchor'] : null
        );
    }

    public function toArray(): array
    {
        return [
            'email'     => $this->email,
            'lists'     => $this->lists,
            'fields'    => $this->fields,
            'language'  => $this->language,
            'returnUrl' => $this->returnUrl,
            'createdAt' => $this->createdAt,
            'anchor'    => $this->anchor,
        ];
    }

    public function with(array $changes): static
    {
        return static::fromArray([...$this->toArray(), ...$changes]);
    }
}
