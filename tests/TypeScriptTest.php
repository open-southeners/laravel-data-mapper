<?php

namespace OpenSoutheners\LaravelDataMapper\Tests;

use Illuminate\Support\Facades\Schema;
use OpenSoutheners\LaravelDataMapper\Attributes\AsType;
use OpenSoutheners\LaravelDataMapper\Support\TypeScript;
use Workbench\App\Models\Post;

use function OpenSoutheners\LaravelDataMapper\map;

class TypeScriptTest extends TestCase
{
    public function test_it_exports_a_named_enum_and_a_dto_referencing_it(): void
    {
        $result = (string) map(TypeScriptDto::class)->to(TypeScript::class);

        $this->assertStringContainsString('status: PublicationStatus', $result);
        $this->assertStringContainsString('export enum PublicationStatus', $result);
        $this->assertStringContainsString('Published = 1', $result);
    }

    public function test_it_rejects_non_backed_enums(): void
    {
        $this->expectExceptionMessage('Non backed enums are not supported');

        map(TypeScriptUnitEnum::class)->to(TypeScript::class);
    }

    public function test_it_quotes_and_escapes_string_backed_enum_values(): void
    {
        $result = (string) map(TypeScriptStringEnum::class)->to(TypeScript::class);

        $this->assertStringContainsString('Plain = "published"', $result);
        $this->assertStringContainsString('Escaped = "say \\"hello\\""', $result);
    }

    public function test_recursive_references_reuse_the_declaration_name(): void
    {
        $result = (string) map(TypeScriptTree::class)->to(TypeScript::class);

        $this->assertSame(1, substr_count($result, 'export type TypeScriptTree'));
        $this->assertSame(1, substr_count($result, 'export type TypeScriptBranch'));
        $this->assertStringContainsString('parent: TypeScriptTree | null', $result);
        $this->assertStringContainsString('branch: TypeScriptBranch | null', $result);
        $this->assertStringContainsString('tree: TypeScriptTree | null', $result);
    }

    public function test_it_translates_model_column_types_and_nullability(): void
    {
        $types = [
            'number' => ['int2', 'int4', 'int8', 'smallint', 'bigserial', 'serial', 'float', 'double', 'decimal', 'oid'],
            'bool' => ['boolean'],
            'string' => ['numeric', 'varchar', 'text', 'date', 'timestamp', 'timestamptz', 'time', 'interval', 'json', 'jsonb', 'bytea', 'cidr', 'inet', 'macaddr', 'uuid'],
            'any' => ['custom'],
        ];
        $columns = [];
        $expected = [];

        foreach ($types as $type => $columnTypes) {
            foreach ($columnTypes as $columnType) {
                $nullable = $columnType === 'uuid';
                $columns[] = ['name' => $columnType, 'type_name' => $columnType, 'nullable' => $nullable];
                $expected[] = "{$columnType}: {$type}".($nullable ? ' | null' : '');
            }
        }

        $schema = Schema::getFacadeRoot();
        Schema::shouldReceive('getColumns')->with('posts')->once()->andReturn($columns);

        try {
            $this->assertSame(
                "export type Post = {\n".implode(",\n", $expected).",\n};\n\n",
                (string) map(Post::class)->to(TypeScript::class)
            );
        } finally {
            Schema::swap($schema);
        }
    }
}

final class TypeScriptDto
{
    public function __construct(public TypeScriptBackedEnum $status) {}
}

#[AsType('PublicationStatus')]
enum TypeScriptBackedEnum: int
{
    case Published = 1;
}

enum TypeScriptUnitEnum
{
    case Published;
}

enum TypeScriptStringEnum: string
{
    case Plain = 'published';
    case Escaped = 'say "hello"';
}

final class TypeScriptTree
{
    public function __construct(public ?self $parent = null, public ?TypeScriptBranch $branch = null) {}
}

final class TypeScriptBranch
{
    public function __construct(public ?TypeScriptTree $tree = null) {}
}
