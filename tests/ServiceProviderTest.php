<?php

namespace OpenSoutheners\LaravelDataMapper\Tests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use OpenSoutheners\LaravelDataMapper\Attributes\Validate;
use OpenSoutheners\LaravelDataMapper\Contracts\RouteTransferableObject;

class ServiceProviderTest extends TestCase
{
    public function test_config_defaults_resolve_without_publishing()
    {
        $this->assertTrue(config('data-mapper.normalise_properties'));
        $this->assertSame('array', config('data-mapper.map_arrays_through'));
    }

    public function test_types_generation_config_no_longer_exists()
    {
        $this->assertNull(config('data-mapper.types_generation'));
    }

    public function test_controller_receives_a_dto_mapped_from_validated_request_and_route_data(): void
    {
        Route::post('/articles/{slug}', fn (RouteArticleData $data) => response()->json($data));

        $this->postJson('/articles/test', ['title' => 'Example', 'extra' => 'Discarded'])
            ->assertOk()
            ->assertExactJson(['title' => 'Example', 'slug' => 'test', 'extra' => null]);

        $this->postJson('/articles/test', ['extra' => 'Discarded'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');
    }
}

#[Validate(RouteArticleRequest::class)]
final class RouteArticleData implements RouteTransferableObject
{
    public function __construct(public string $title, public string $slug, public ?string $extra = null) {}
}

final class RouteArticleRequest extends FormRequest
{
    public function rules(): array
    {
        return ['title' => 'required|string'];
    }
}
