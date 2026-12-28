# Contributing

```bash
composer install
composer ci            # must pass before you open a pull request
composer test:runtime  # needs Docker; run it when you change an adapter
```

- Add a test that fails without your change.
- The core must not depend on a framework or runtime. `DependencyBoundaryTest` checks this.
- Check the behavior of FrankenPHP, Octane and Laravel in their source or on a real server, not from memory.
- Update the documentation and `CHANGELOG.md` when behavior changes.
