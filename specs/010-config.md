# Configuration

## Config file

By default, `.dits.php` in the current directory or the nearest parent that has one, up to the git root. Can be overridden with `--config=path`.

- If `--config` is provided and the file doesn't exist → error.
- If no `--config` and `.dits.php` doesn't exist → default config (all defaults).
- CLI options always take precedence over config values.

## Format

```php
<?php

use DaveLiddament\TestSelector\Config\DitsConfig;

return DitsConfig::create()
    ->sourceDir('src/')
    ->commit('abc123')
    ->includeUnstaged()
    ->format('phpunit-filter');
```

All methods are optional — omitted values use defaults.

## Available options

| Method | Default | Used by |
|---|---|---|
| `sourceDir(string)` | `src/` | generate-tcr |
| `commit(string)` | `git rev-parse HEAD` | generate-tcr |
| `output(string)` | stdout | generate-tcr |
| `includeUnstaged()` | `false` | dits |
| `format(string)` | `list` | dits |
| `ignore(string ...)` | see below | dits |

### `ignore`

Adds files that don't affect tests, so that changing them doesn't run the whole suite. Paths are relative to the project root. A path ending in `/` is a directory. Others are patterns, in which `*` doesn't match `/`. These are always ignored: `*.md`, `.editorconfig`, `.gitattributes`, `.github/`, `.gitignore`, `LICENCE`, `LICENSE`, `docs/` and `tcr.json`.

## CLI override

CLI options always win. For example, `--source-dir=lib/` overrides whatever `sourceDir()` is set in the config.
