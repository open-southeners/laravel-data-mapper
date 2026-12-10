# Current issues (v4-refactor)

## Morph model resolution not ported from v3
- **Where**: `src/Mappers/ModelDataMapper.php` (large commented block at bottom)
- **What**: v3 `BindModel` morph resolution (`getMorphModel`, `ModelWith`, `using`) is commented out; `#[ResolveModel]`/`#[ModelWith]` attributes exist but are unwired.
- **Fix**: Port after mapper-selection refactor lands, implemented against `supports()`/priority semantics. Explicitly deferred this round (known-gaps fix round only covered U1–U7 above).

## PHPStan baseline

The maximum-level PHPStan check uses `phpstan-baseline.neon` for existing findings, most of which concern missing generic and iterable value types. Remove the corresponding baseline entries as each finding is fixed.
