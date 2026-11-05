<?php

namespace TearoomOne\DoubleOptIn;

/**
 * Extra form fields that are passed through to the provider.
 *
 * Option shape:
 * 'fields' => [
 *     'firstname' => ['key' => 'firstname', 'required' => true, 'autocomplete' => 'given-name'],
 *     'place'     => ['label' => ['de' => 'Wohnort', 'en' => 'Place'], 'key' => 'city'],
 * ]
 */
class Fields
{
    public const MAX_LENGTH = 200;

    /** @var array<string, array{label: string|array|null, key: string, required: bool, type: string, autocomplete: string|null}> */
    protected array $fields = [];

    public function __construct(protected Config $config, protected Texts $texts)
    {
        foreach ((array)$config->get('fields', []) as $name => $field) {
            // A plain value is the provider key
            if (is_array($field) === false) {
                $field = ['key' => (string)$field];
            }

            $name = (string)$name;

            $this->fields[$name] = [
                'label'        => $field['label'] ?? null,
                'key'          => (string)($field['key'] ?? $name),
                'required'     => (bool)($field['required'] ?? false),
                'type'         => (string)($field['type'] ?? 'text'),
                'autocomplete' => $field['autocomplete'] ?? null,
            ];
        }
    }

    /**
     * @return array<int, string>
     */
    public function names(): array
    {
        return array_keys($this->fields);
    }

    public function get(string $name): array|null
    {
        return $this->fields[$name] ?? null;
    }

    public function label(string $name, string|null $language = null): string
    {
        $label = $this->texts->pick($this->fields[$name]['label'] ?? null, $language);

        return $label ?? $this->texts->get('field.' . $name, $language);
    }

    /**
     * Known fields only, trimmed and cut to a sane length
     *
     * @return array<string, string>
     */
    public function clean(array $input): array
    {
        $values = [];

        foreach ($this->fields as $name => $field) {
            $value = $input[$name] ?? '';
            $value = is_scalar($value) ? trim((string)$value) : '';

            // No line breaks or control characters in provider fields
            $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';

            if ($value !== '') {
                $values[$name] = mb_substr($value, 0, static::MAX_LENGTH);
            }
        }

        return $values;
    }

    /**
     * Names of required fields that are empty
     *
     * @return array<int, string>
     */
    public function missing(array $values): array
    {
        $missing = [];

        foreach ($this->fields as $name => $field) {
            if ($field['required'] === true && ($values[$name] ?? '') === '') {
                $missing[] = $name;
            }
        }

        return $missing;
    }

    /**
     * Maps form field names to provider field keys
     *
     * @return array<string, string>
     */
    public function map(array $values): array
    {
        $mapped = [];

        foreach ($values as $name => $value) {
            if (isset($this->fields[$name]) === true) {
                $mapped[$this->fields[$name]['key']] = $value;
            }
        }

        return $mapped;
    }
}
