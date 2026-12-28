# End-to-end test

A full pipeline test using a real git repository:

1. Create a temp directory and initialise a git repo.
2. Commit source files with known coverage.
3. Generate a TCR from coverage XML fixtures.
4. Make a code change and commit.
5. Run dits with the TCR.
6. Verify the correct tests are selected.
7. Clean up.

Cases that depend on how git itself behaves are also covered with a real repository:

- running from a subdirectory
- a changed file with a non-ASCII name
- a changed file that `.gitattributes` marks as binary
- a TCR whose commit isn't in the repository, or is really a git option such as `--output=file`

## Running the selected tests

The README's commands are run in a shell, with real coverage and a real PHPUnit, to check which tests PHPUnit then runs:

- a change runs only the tests affected by it, with all their data sets, whatever the data sets are called
- a new or changed test class runs all its tests, including new ones
- a changed constant runs the tests of its class
- a changed `phpunit.xml` runs everything
- no change runs nothing
- if `dits` fails, everything runs, and the error is on stderr
