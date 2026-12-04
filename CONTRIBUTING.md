# Contributing

Thanks for helping out!

1. Fork the repository and create a branch.
2. Install dependencies: `composer install`.
3. Make your change and add tests for it.
4. Run the tests: `composer test`.
5. Open a pull request describing what changed and why.

## Compatibility rules

This package supports Laravel 8 to 13 and PHP 7.3 to 8.5, so code in `src/` and `tests/` must run on PHP 7.3:

- no typed properties, arrow functions (`fn`), `match`, enums, `readonly`, constructor property promotion, union types, named arguments, nullsafe operator (`?->`) or `??=`;
- no trailing commas in parameter lists;
- prefer feature checks (`method_exists`, `class_exists`) over version checks when using framework APIs;
- tests must work on PHPUnit 9 to 13: name test methods `test_*` and don't use docblock annotations or data providers.

To test against a specific Laravel version:

```bash
composer require --dev "laravel/framework:^11.0" "orchestra/testbench:^9.0" --no-update
composer update
composer test
```
