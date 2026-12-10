<?php

namespace LaraSlice\Slices\DataImport\Services;

use LaraSlice\Slices\DataImport\Exceptions\DataImportException;

/**
 * Import definitions AS DATA (DI-R1), read from
 * config `laraslice.dataimport.definitions`. A definition:
 * target slice, field list, mapping (source column =>
 * {field, transform}), natural key, duplicate mode
 * (skip|update), required fields, verifier fields.
 * Validation happens at definition time: an unknown target
 * field or an unknown transform is a declared error and the
 * definition imports nothing.
 */
class ImportDefinitionRegistry
{
    /** The whole declared transform set (spec §2). */
    public const TRANSFORMS = ['trim', 'lower', 'int', 'date', 'hash-verifier'];

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        return (array) config('laraslice.dataimport.definitions', []);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws DataImportException unknown definition name
     */
    public function get(string $name): array
    {
        $definition = $this->all()[$name] ?? null;
        if ($definition === null) {
            throw DataImportException::validation('dataimport.unknown_field', 'That import definition does not exist.');
        }
        $this->validate($definition);

        return $definition;
    }

    /**
     * Definition-time validation (DI-R1).
     *
     * @param  array<string, mixed>  $definition
     *
     * @throws DataImportException
     */
    public function validate(array $definition): void
    {
        $fields = (array) ($definition['fields'] ?? []);
        foreach ((array) ($definition['mapping'] ?? []) as $spec) {
            if (! in_array($spec['field'] ?? null, $fields, true)) {
                throw DataImportException::validation('dataimport.unknown_field', 'That definition maps to an unknown target field.');
            }
            if (! in_array($spec['transform'] ?? null, self::TRANSFORMS, true)) {
                throw DataImportException::validation('dataimport.unknown_transform', 'That definition uses an unknown transform.');
            }
        }
        foreach ((array) ($definition['natural_key'] ?? []) as $keyField) {
            if (! in_array($keyField, $fields, true)) {
                throw DataImportException::validation('dataimport.unknown_field', "That definition's natural key is not a target field.");
            }
        }
        if (! in_array($definition['mode'] ?? 'skip', ['skip', 'update'], true)) {
            throw DataImportException::validation('dataimport.unknown_field', "That definition's duplicate mode is not declared.");
        }
    }
}
