# Releasing

Packagist reads one package per repository, so each folder in `packages/` is published from its own read-only repository.

Once, before the first release:

1. Create the empty repositories `php-worker-guard-core`, `php-worker-guard-frankenphp` and `php-worker-guard-laravel-octane`.
2. After the first push below, submit each of them on [Packagist](https://packagist.org/packages/submit).
3. Turn on private vulnerability reporting in the settings of the main repository, because `SECURITY.md` refers to it.

For every release:

1. Check that CI passes, and move the entries in `CHANGELOG.md` from "Unreleased" to the new version.
2. Tag the main repository, for example `v0.1.0`.
3. Split and push each package:

```bash
version=v0.1.0
for package in core frankenphp laravel-octane; do
    commit=$(git subtree split --prefix="packages/$package" "$version")
    git push "git@github.com:gajendrarahul/php-worker-guard-$package.git" \
        "$commit:refs/heads/main" "$commit:refs/tags/$version"
done
```

All packages get the same version. The adapters require `php-worker-guard/core: ^0.1`, so change that when the minor version changes.
