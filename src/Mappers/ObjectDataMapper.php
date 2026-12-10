<?php

namespace OpenSoutheners\LaravelDataMapper\Mappers;

use Illuminate\Container\Container;
use Illuminate\Contracts\Container\ContextualAttribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use OpenSoutheners\LaravelDataMapper\Attributes\NormaliseProperties;
use OpenSoutheners\LaravelDataMapper\Exceptions\UnresolvableContextualAttributeException;
use OpenSoutheners\LaravelDataMapper\MappingValue;
use OpenSoutheners\LaravelDataMapper\PropertyInfoExtractor;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;
use stdClass;
use Symfony\Component\TypeInfo\Type;

use function OpenSoutheners\ExtendedPhp\Strings\is_json_structure;
use function OpenSoutheners\LaravelDataMapper\map;

class ObjectDataMapper extends DataMapper
{
    public function supports(MappingValue $mappingValue): bool
    {
        if (! $mappingValue->objectClass) {
            return false;
        }

        if (is_a($mappingValue->objectClass, Collection::class, true) || is_a($mappingValue->objectClass, Model::class, true)) {
            return false;
        }

        if ($mappingValue->objectClass === stdClass::class || ! class_exists($mappingValue->objectClass) || ! (new ReflectionClass($mappingValue->objectClass))->isInstantiable()) {
            return false;
        }

        return (is_array($mappingValue->data) && ($mappingValue->data === [] || Arr::isAssoc($mappingValue->data)))
            || (is_string($mappingValue->data) && is_json_structure($mappingValue->data));
    }

    public function resolve(MappingValue $mappingValue): mixed
    {
        $class = new ReflectionClass($mappingValue->objectClass);

        $data = [];

        $mappingData = is_string($mappingValue->data) ? json_decode($mappingValue->data, true) : $mappingValue->data;

        $propertiesData = array_combine(
            array_map(fn ($key) => $this->normalisePropertyKey($class, $key), array_keys($mappingData)),
            array_values($mappingData)
        );

        foreach ($class->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $key = $property->getName();
            $containerAttribute = $mappingValue->resolveContextualAttributes
                ? ($property->getAttributes(ContextualAttribute::class, ReflectionAttribute::IS_INSTANCEOF)[0] ?? null)
                : null;

            if ($containerAttribute) {
                $data[$key] = $this->resolveContainerAttribute($containerAttribute, $class, $property);

                continue;
            }

            if (! array_key_exists($key, $propertiesData)) {
                continue;
            }

            $value = $propertiesData[$key];
            $type = app(PropertyInfoExtractor::class)->typeInfo($class->getName(), $key);

            if ($value === null || $type === null) {
                $data[$key] = $value;

                continue;
            }

            if ($type instanceof Type\NullableType) {
                $type = $type->getWrappedType();
            }

            $path = ($mappingValue->path ? $mappingValue->path.'.' : '').$property->getName();

            if ($type instanceof Type\CollectionType) {
                $unwrappedType = app(PropertyInfoExtractor::class)->unwrapType($type);
                $collectionValueType = $type->getCollectionValueType();

                // A plain `array`/`?array` (or `Collection`) property with no
                // docblock generic resolves its value type as unresolved
                // `mixed`, which isn't a mappable target. Mapping every item
                // to it would throw, so the raw value is kept as-is instead,
                // still wrapped into the declared collection type (e.g. a
                // `Collection`-typed property still gets a `Collection`).
                if ((string) $collectionValueType === 'mixed') {
                    $data[$key] = is_a((string) $unwrappedType, Collection::class, true) && (is_array($value) || $value instanceof Collection)
                        ? Collection::make($value)
                        : $value;

                    continue;
                }

                $data[$key] = map($value)
                    ->withContext($property, $path)
                    ->resolveContextualAttributes($mappingValue->resolveContextualAttributes)
                    ->through((string) $unwrappedType)
                    ->to((string) $collectionValueType);

                continue;
            }

            $data[$key] = match (true) {
                $type instanceof Type\ObjectType => map($value)
                    ->withContext($property, $path)
                    ->resolveContextualAttributes($mappingValue->resolveContextualAttributes)
                    ->when(
                        is_array($value) && Arr::isAssoc($value),
                        fn ($mapper) => $mapper->withProvidedKeys(array_keys($value))
                    )
                    ->to((string) $type),
                default => $value,
            };
        }

        // Public properties the constructor doesn't take are set once the
        // instance exists (readonly ones can only be written from inside the
        // class, so those are left to the constructor).
        $constructorParameters = array_map(
            fn (ReflectionParameter $parameter) => $parameter->getName(),
            $class->getConstructor()?->getParameters() ?? []
        );

        $instance = new $mappingValue->objectClass(...Arr::only($data, $constructorParameters));

        foreach (Arr::except($data, $constructorParameters) as $key => $value) {
            if (! $class->getProperty($key)->isReadOnly()) {
                $instance->{$key} = $value;
            }
        }

        return $instance;
    }

    /**
     * Cache of whether the installed container's `resolveFromAttribute()` needs
     * a second `ReflectionParameter` argument (Laravel 13).
     */
    protected static ?bool $resolveFromAttributeNeedsParameter = null;

    /**
     * Resolve a container contextual attribute (e.g. `#[Authenticated]`, `#[Inject]`)
     * into its value, bridging the signature change of
     * `Container::resolveFromAttribute()`: Laravel 12 takes the attribute
     * alone and Laravel 13 also requires its constructor parameter.
     *
     * @param  ReflectionAttribute<ContextualAttribute>  $containerAttribute
     * @param  ReflectionClass<object>  $class
     */
    protected function resolveContainerAttribute(ReflectionAttribute $containerAttribute, ReflectionClass $class, ReflectionProperty $property): mixed
    {
        $parameter = $this->constructorParameterFor($class, $property);

        if (! static::containerResolveFromAttributeNeedsParameter()) {
            return app()->resolveFromAttribute($containerAttribute);
        }

        return app()->resolveFromAttribute($containerAttribute, $parameter);
    }

    /**
     * Whether the container's `resolveFromAttribute()` method requires a second
     * `ReflectionParameter` argument on the currently installed Laravel version.
     *
     * Detected via reflection (not version sniffing) and cached statically since
     * the installed framework's signature never changes within a request.
     */
    protected static function containerResolveFromAttributeNeedsParameter(): bool
    {
        return static::$resolveFromAttributeNeedsParameter ??= (new ReflectionMethod(Container::class, 'resolveFromAttribute'))->getNumberOfParameters() > 1;
    }

    /**
     * Find the constructor parameter matching a property carrying a contextual
     * attribute, needed to satisfy Laravel 13+'s `resolveFromAttribute()` signature.
     *
     * Constructor-promoted properties always have one; a plain property with a
     * same-named constructor parameter is also supported. Anything else can't be
     * resolved and throws a clear exception instead of the confusing
     * `ArgumentCountError` this replaces.
     *
     * @param  ReflectionClass<object>  $class
     */
    protected function constructorParameterFor(ReflectionClass $class, ReflectionProperty $property): ReflectionParameter
    {
        $constructor = $class->getConstructor();

        foreach ($constructor?->getParameters() ?? [] as $constructorParameter) {
            if ($constructorParameter->getName() === $property->getName()) {
                return $constructorParameter;
            }
        }

        throw UnresolvableContextualAttributeException::forProperty($class, $property);
    }

    /**
     * Normalise property key using camel case or original.
     */
    protected function normalisePropertyKey(ReflectionClass $class, string $key): ?string
    {
        $normaliseProperty = count($class->getAttributes(NormaliseProperties::class)) > 0
            ?: (app('config')->get('data-mapper.normalise_properties') ?? true);

        if (! $normaliseProperty) {
            return $key;
        }

        // The key as given wins, then its camelCase form (`user_id` => `userId`),
        // then the same without an `_id` suffix (`user_id` => `user`).
        $candidates = [$key, Str::camel($key)];

        if (Str::endsWith($key, '_id')) {
            $withoutId = Str::replaceLast('_id', '', $key);

            array_push($candidates, $withoutId, Str::camel($withoutId));
        }

        foreach ($candidates as $candidate) {
            if (property_exists($class->getName(), $candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
