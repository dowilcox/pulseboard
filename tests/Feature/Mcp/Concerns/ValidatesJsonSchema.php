<?php

namespace Tests\Feature\Mcp\Concerns;

use PHPUnit\Framework\Assert;
use stdClass;

/**
 * A small, strict JSON Schema checker for the subset the MCP output schemas
 * use (type, properties, required, items, enum, anyOf, additionalProperties).
 *
 * Stricter than JSON Schema on purpose:
 *  - a schema keyword it does not know fails the test, so it can never pass
 *    a schema by ignoring part of it;
 *  - an object schema that lists properties must list every key the data
 *    has (as if additionalProperties were false), so a field added to
 *    Presenter without a schema update is caught.
 *
 * Data must be decoded with objects as stdClass (json_decode($json, false)),
 * so `{}` and `[]` stay distinguishable.
 */
trait ValidatesJsonSchema
{
    private const KNOWN_KEYWORDS = ['type', 'properties', 'required', 'items', 'enum', 'anyOf', 'additionalProperties', 'description', 'title'];

    /**
     * @return list<string> Errors, empty when $data matches.
     */
    protected function schemaErrors(array $schema, mixed $data, string $path = '$'): array
    {
        $unknown = array_diff(array_keys($schema), self::KNOWN_KEYWORDS);

        if ($unknown !== []) {
            return ["{$path}: schema uses unsupported keyword(s) ".implode(', ', $unknown)];
        }

        if (isset($schema['anyOf'])) {
            foreach ($schema['anyOf'] as $option) {
                if ($this->schemaErrors($option, $data, $path) === []) {
                    return [];
                }
            }

            return ["{$path}: matches none of anyOf"];
        }

        if (isset($schema['type'])) {
            $types = (array) $schema['type'];
            $actual = $this->jsonType($data);

            $typeOk = in_array($actual, $types, true)
                || ($actual === 'integer' && in_array('number', $types, true));

            if (! $typeOk) {
                return ["{$path}: expected ".implode('|', $types).", got {$actual}"];
            }
        }

        if (isset($schema['enum']) && ! in_array($data, $schema['enum'], true)) {
            return ["{$path}: ".json_encode($data).' is not one of '.json_encode($schema['enum'])];
        }

        $errors = [];

        if ($data instanceof stdClass) {
            $values = get_object_vars($data);

            foreach ($schema['required'] ?? [] as $key) {
                if (! array_key_exists($key, $values)) {
                    $errors[] = "{$path}: missing required property \"{$key}\"";
                }
            }

            if (isset($schema['properties'])) {
                foreach ($values as $key => $value) {
                    if (! array_key_exists($key, $schema['properties'])) {
                        $errors[] = "{$path}: property \"{$key}\" is not declared in the schema";

                        continue;
                    }

                    array_push($errors, ...$this->schemaErrors($schema['properties'][$key], $value, "{$path}.{$key}"));
                }
            }
        }

        if (is_array($data) && isset($schema['items'])) {
            foreach ($data as $i => $item) {
                array_push($errors, ...$this->schemaErrors($schema['items'], $item, "{$path}[{$i}]"));
            }
        }

        return $errors;
    }

    protected function assertMatchesSchema(array $schema, mixed $data, string $message = ''): void
    {
        $errors = $this->schemaErrors($schema, $data);

        Assert::assertSame([], $errors, trim($message."\nOutput does not match its schema:\n".implode("\n", $errors)));
    }

    private function jsonType(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_string($value) => 'string',
            is_array($value) => 'array',
            $value instanceof stdClass => 'object',
            default => get_debug_type($value),
        };
    }
}
