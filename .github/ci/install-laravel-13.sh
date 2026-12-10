#!/usr/bin/env bash
set -euo pipefail

# These Packagist ranges also match releases Laravel lists as patched.
# Keep the framework pinned while this install-only exception is in use.
composer config --json policy.advisories.ignore-id '{
  "PKSA-4hy6-m98j-dz9f": {
    "on-audit": false,
    "reason": "GHSA-5wcm-3v2w-8362 was fixed in Laravel 13.27.0."
  },
  "PKSA-8qx3-n5y5-vvnd": {
    "on-audit": false,
    "reason": "GHSA-78fx-h6xr-vch4 was fixed before Laravel 13."
  }
}'

composer update --with 'laravel/framework:13.46.0' --with 'orchestra/testbench:11.*' \
  --prefer-dist --prefer-stable --no-interaction --no-progress
