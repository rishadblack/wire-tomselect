# Contributing

Contributions are welcome and will be fully credited.

Contributions are accepted via Pull Requests on [Github](https://github.com/rishadblack/wire-tomselect).

## Running the checks

```bash
composer install && npm install
composer test                             # feature tests
npm run build:test && composer test:browser
composer analyse
composer format
```

Set `TEST_DATABASE=mysql` or `pgsql` to run the feature tests on a local server with a database named `testing` (see `tests/TestCase.php`). Playwright is held at 1.65 because Pest's browser plugin cannot start 1.66.1.

## Pull Requests

- **Add tests!** - Your patch won't be accepted if it doesn't have tests.

- **Document any change in behaviour** - Make sure the `readme.md` and any other relevant documentation are kept up-to-date.

- **Consider our release cycle** - We try to follow [SemVer v2.0.0](http://semver.org/). Randomly breaking public APIs is not an option.

- **One pull request per feature** - If you want to do more than one thing, send multiple pull requests.

- **Send coherent history** - Make sure each individual commit in your pull request is meaningful. If you had to make multiple intermediate commits while developing, please [squash them](http://www.git-scm.com/book/en/v2/Git-Tools-Rewriting-History#Changing-Multiple-Commit-Messages) before submitting.


**Happy coding**!
