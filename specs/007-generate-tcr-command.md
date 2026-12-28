# generate-tcr command

Generates a JSON Test Coverage Report (TCR) from PHPUnit's `--coverage-xml` output.

## Usage

```
bin/generate-tcr <coverage-xml-dir> [--source-dir=<dir>] [--commit=<sha>]
```

## Arguments

- `coverage-xml-dir` (required) — path to the directory containing PHPUnit's `--coverage-xml` output

## Options

- `--source-dir` / `-s` (optional) — project directory the coverage paths are relative to; if omitted, detected from the coverage XML. If the coverage was collected outside the current git repository, the command fails and asks for this option
- `--commit` / `-c` (optional) — commit SHA to record in the TCR; if omitted, runs `git rev-parse HEAD`
- `--output` / `-o` (optional) — write TCR to file instead of stdout

## Output

Streams JSON to stdout (or to file if `--output` is given). The JSON structure is:

```json
{
  "version": 2,
  "commitIdentifier": "<sha>",
  "testCoverages": [
    {
      "testName": "App\\Tests\\FooTest::testBar",
      "files": {"src/Foo.php": [10, 11], "src/Bar.php": [3]}
    }
  ]
}
```

It is written without whitespace, because large projects have millions of covered lines.

## Versioning

The TCR JSON includes a `version` field. The current version is `2`. Version 1 repeated the file name for every line. The parser refuses to read TCRs with a missing or unknown version, so format changes can be detected explicitly.
