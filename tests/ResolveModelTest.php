<?php

namespace OpenSoutheners\LaravelDataMapper\Tests;

use Exception;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Route;
use OpenSoutheners\LaravelDataMapper\Attributes\ResolveModel;
use Workbench\App\Models\Film;
use Workbench\App\Models\Post;
use Workbench\Database\Factories\PostFactory;

class ResolveModelTest extends TestCase
{
    public function test_it_resolves_a_route_parameter_using_the_key_for_the_model_alias(): void
    {
        $post = PostFactory::new()->create(['slug' => 'example']);

        $this->withMorphMap(['article' => Post::class], function () use ($post) {
            Route::get('/articles/{post}', function () use ($post) {
                $binding = new ResolveModel(['article' => 'slug']);
                $resolved = $binding->getBindingAttribute('post', Post::class, ['tags']);

                $this->assertTrue($post->is($resolved));
                $this->assertTrue($resolved->relationLoaded('tags'));
                $this->assertSame($resolved, request()->route('post'));

                return response()->noContent();
            });

            $this->get('/articles/example')->assertNoContent();
        });
    }

    public function test_it_returns_the_configured_key_when_there_is_no_route_binding(): void
    {
        $this->assertSame('slug', (new ResolveModel('slug'))->getBindingAttribute('post', Post::class, []));
    }

    public function test_it_resolves_multiple_morph_aliases_from_a_custom_discriminator(): void
    {
        $this->withMorphMap(['article' => Post::class, 'film' => Film::class], function () {
            $binding = new ResolveModel(morphTypeFrom: 'subjectKind');

            $this->assertSame([Post::class, Film::class], $binding->getMorphModel('subject', ['subject_kind' => 'article, film']));
        });
    }

    public function test_it_falls_back_to_declared_model_types_when_there_is_no_matching_morph_alias(): void
    {
        $this->withMorphMap([], function () {
            $this->assertSame(
                [ResolveModelUnmappedPost::class],
                (new ResolveModel)->getMorphModel('subject', ['subject_type' => 'custom-post'], [ResolveModelUnmappedPost::class])
            );
        });
    }

    public function test_it_rejects_an_unknown_morph_type(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Morph type not found');

        (new ResolveModel)->getMorphModel('subject', ['subject_type' => 'unknown']);
    }

    public function test_it_requires_a_morph_type(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Morph type must be specified');

        (new ResolveModel)->getMorphModel('subject', []);
    }

    private function withMorphMap(array $map, callable $test): void
    {
        $previousMap = Relation::morphMap();
        Relation::morphMap($map, merge: false);

        try {
            $test();
        } finally {
            Relation::morphMap($previousMap, merge: false);
        }
    }
}

final class ResolveModelUnmappedPost extends Post
{
    public function getMorphClass(): string
    {
        return 'custom-post';
    }
}
