<?php

namespace OpenSoutheners\LaravelDataMapper\Tests;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Enum;
use OpenSoutheners\LaravelDataMapper\Attributes\Authenticated;
use OpenSoutheners\LaravelDataMapper\Support\ValidationRules;
use Workbench\App\Enums\PostStatus;
use Workbench\App\Models\User;

use function OpenSoutheners\LaravelDataMapper\map;

class ValidationRulesTest extends TestCase
{
    public function test_it_maps_dto_types_to_validation_rules(): void
    {
        $rules = map(ValidationRulesDto::class)->to(ValidationRules::class);

        $this->assertSame(['string'], $rules['title']);
        $this->assertSame(['integer'], $rules['count']);
        $this->assertSame(['numeric'], $rules['rating']);
        $this->assertSame(['boolean'], $rules['visible']);
        $this->assertSame(['string', 'numeric', 'nullable'], $rules['author']);
        $this->assertSame(['nullable', 'integer'], $rules['reference']);
        $this->assertSame([], $rules['tags']);
        $this->assertSame([], $rules['groups']);
        $this->assertSame(['string', 'nullable'], $rules['note']);
        $this->assertInstanceOf(Enum::class, $rules['status'][0]);

        $this->assertTrue(Validator::make(['status' => 'published'], $rules->toArray())->passes());
        $this->assertTrue(Validator::make(['status' => 'invalid'], $rules->toArray())->fails());
    }

    public function test_generated_rules_can_be_overridden_and_removed(): void
    {
        $rules = (new ValidationRules)->fromClass(ValidationRulesDto::class);

        $this->assertTrue(isset($rules['title']));

        $rules['title'] = ['required', 'string'];
        $this->assertSame(['required', 'string'], $rules->toArray()['title']);

        unset($rules['title']);
        $this->assertFalse(isset($rules['title']));
    }
}

final class ValidationRulesDto
{
    public string $note = '';

    /**
     * @param  list<string>  $tags
     * @param  list<list<string>>  $groups
     */
    public function __construct(
        public string $title,
        public int $count,
        public float $rating,
        public bool $visible,
        public PostStatus $status,
        #[Authenticated] public User $author,
        public int|string $reference,
        public array $tags,
        public array $groups,
    ) {}
}
