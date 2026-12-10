<?php

namespace LaraSlice\Tests\Unit\DataImport;

use LaraSlice\Slices\DataImport\Exceptions\DataImportException;
use LaraSlice\Slices\DataImport\Services\DataImportGate;
use LaraSlice\Slices\DataImport\Services\ImportDefinitionRegistry;
use LaraSlice\Tests\TestCase;

/**
 * Data Import definition registry (DI-R1): definitions are
 * data, validated at definition time.
 */
class ImportDefinitionRegistryTest extends TestCase
{
    private function registry(): ImportDefinitionRegistry
    {
        return app(ImportDefinitionRegistry::class);
    }

    private function definition(array $overrides = []): array
    {
        return array_merge([
            'target' => 'users',
            'fields' => ['name', 'email', 'password', 'status'],
            'mapping' => [
                'Name' => ['field' => 'name', 'transform' => 'trim'],
                'Email' => ['field' => 'email', 'transform' => 'lower'],
            ],
            'natural_key' => ['email'],
            'mode' => 'skip',
            'required' => ['name', 'email'],
            'verifier_fields' => ['password'],
        ], $overrides);
    }

    public function test_gate_is_off_by_default(): void
    {
        $this->assertFalse(DataImportGate::enabled());
    }

    public function test_the_declared_transform_set_is_exactly_the_spec_set(): void
    {
        $this->assertSame(['trim', 'lower', 'int', 'date', 'hash-verifier'], ImportDefinitionRegistry::TRANSFORMS);
    }

    public function test_a_valid_definition_passes_validation(): void
    {
        $this->registry()->validate($this->definition());
        $this->assertArrayHasKey('users_import', $this->registry()->all());
        $this->assertSame('skip', $this->registry()->get('users_import')['mode']);
    }

    public function test_unknown_target_field_is_a_declared_error(): void
    {
        $definition = $this->definition();
        $definition['mapping']['Email'] = ['field' => 'emial', 'transform' => 'lower'];
        try {
            $this->registry()->validate($definition);
            $this->fail('expected unknown_field');
        } catch (DataImportException $e) {
            $this->assertSame('dataimport.unknown_field', $e->errorCode);
            $this->assertSame(422, $e->httpStatus());
        }
    }

    public function test_unknown_natural_key_field_is_a_declared_error(): void
    {
        try {
            $this->registry()->validate($this->definition(['natural_key' => ['ssn']]));
            $this->fail('expected unknown_field');
        } catch (DataImportException $e) {
            $this->assertSame('dataimport.unknown_field', $e->errorCode);
        }
    }

    public function test_unknown_transform_is_a_declared_error(): void
    {
        $definition = $this->definition();
        $definition['mapping']['Name'] = ['field' => 'name', 'transform' => 'shout'];
        try {
            $this->registry()->validate($definition);
            $this->fail('expected unknown_transform');
        } catch (DataImportException $e) {
            $this->assertSame('dataimport.unknown_transform', $e->errorCode);
        }
    }

    public function test_unknown_definition_name_is_rejected(): void
    {
        try {
            $this->registry()->get('nope_import');
            $this->fail('expected unknown_field');
        } catch (DataImportException $e) {
            $this->assertSame('dataimport.unknown_field', $e->errorCode);
        }
    }
}
