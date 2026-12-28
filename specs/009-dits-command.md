# dits command

Selects tests to run based on code changes since the coverage was collected.

## Usage

```
cat coverage.json | bin/dits [--include-unstaged] [--format=list]
bin/dits --format=phpunit-filter < coverage.json
```

## Input

TCR JSON via stdin. The `commitIdentifier` from the TCR is used as the git ref to diff against.

## Options

- `--include-unstaged` / `-u` — include uncommitted working tree changes and untracked files. Without it, a warning on stderr says if uncommitted changes to tracked files were ignored
- `--format` / `-f` (default: `list`) — output format: `list`, `phpunit-filter`, `json`

## Output formats

### `list` (default)
One test name per line.

`list` and `json` only contain tests that are in the TCR. If a new or changed test class is selected, a warning on stderr says that its new tests are missing.

### `phpunit-filter`
A `--filter` option for PHPUnit, used as `phpunit $(bin/dits --format=phpunit-filter < tcr.json)`:

```
--filter='^(App\\Tests\\FooTest::(testBar|testBaz)|App\\Tests\\QuxTest::(testQux))(\s|$)'
```

- It never contains whitespace, because the shell would split it into several arguments.
- A test with a data provider is selected with all its data sets. PHPUnit names them differently in coverage (`testBar#0`) and in filters (`testBar with data set #0`).
- When no tests are selected, the filter matches nothing. Empty output would make PHPUnit run the whole suite.
- New and changed test classes are matched with `(^|\\)(FooTest)::`, so their new tests run too.
- When every test is selected because the effect of a change is unknown, nothing is written to stdout, so PHPUnit runs the whole suite. stderr names the file.
- PHPUnit silently runs nothing if a filter is longer than about 30,000 bytes. Above 20,000 bytes, whole classes are selected instead. If that is still too long, or a PHPT test is selected, nothing is written to stdout, so PHPUnit runs the whole suite, and stderr says so.

### `json`
JSON array of test name strings. `[]` when no tests are selected.

## Errors

Errors are written to stderr. stdout stays empty, so the command above runs the whole suite if `dits` fails.

## Exit codes

- **0** — success (tests selected, or no tests to run)
- **1** — input error (invalid TCR JSON, empty stdin, unsupported TCR version, unknown format). The underlying error message is included in the output.
- **2** — git error (diff failed, or commit not found in local repo)
