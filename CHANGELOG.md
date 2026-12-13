# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html). The consumer
contract (the `promptlib_*` functions, the value objects, the
`promptlib_render` filter and the exception codes) is version `1.0`.

## [Unreleased]

### Fixed

- Deleting a template: a plain `wp_delete_post()` on a template that is not
  in the trash now trashes it, as core does for posts and pages. Core
  deletes a custom post type permanently on the first call, and XML-RPC
  `wp.deletePost` checks only `delete_post`, so a user with only
  `promptlib_edit` could delete any template permanently, skipping the trash
  and the `promptlib_manage` check (case 85). On a site with no trash
  (`EMPTY_TRASH_DAYS` 0) every template delete now needs `promptlib_manage`.
  ([#36](https://github.com/IndianOpinion/prompt-library/issues/36))
- The `delete_post` capability mapping for templates now keeps a
  `do_not_allow` set by an earlier `map_meta_cap` callback, instead of
  replacing it with the plugin's own capability.
  ([#34](https://github.com/IndianOpinion/prompt-library/issues/34))
- Writes now report their rows affected on a real site. Every write statement
  began with its marker comment, and core's `wpdb::query()` only counts rows
  affected when the SQL begins with INSERT, UPDATE, DELETE or REPLACE, so each
  write ran but reported 0: publishing stored the version and then failed
  with `promptlib_conflict` (a second row was written on the retry), an import
  stopped after its first version, and the runner refused every run as over
  the daily cap. The marker now follows the verb. The test `wpdb` applies
  core's return rule, and a new database suite runs the statements on MySQL
  and MariaDB through core's own `wpdb`.
- Test runner: the per-user run lock is now taken with a single `INSERT
  IGNORE`, and an expired lock is taken over with a single conditional
  `UPDATE`. It used `add_option()`, which in core reads and then upserts, so
  two simultaneous requests from one user could both get the lock. A lock
  released between the two statements is taken on a second `INSERT`, and a
  request that overran its lock no longer deletes the lock another request
  took over. ([#8](https://github.com/IndianOpinion/prompt-library/issues/8))
- Test runner: the per-minute rate is counted with one conditional `UPDATE`
  on a per-user options row (`promptlib_rate_<user>`) instead of a transient
  read and then written, so two requests at the limit can no longer both
  pass. ([#8](https://github.com/IndianOpinion/prompt-library/issues/8))
- Import: an import that stops part way (a database error or a version
  number taken at the same moment) now leaves the template marked as
  unfinished instead of silently half-imported. Every row it wrote is kept.
  The editor, the template list and the import screen say so. Importing the
  same file again finishes it (see Changed), and making one of its versions
  live by hand finishes it too.
  ([#4](https://github.com/IndianOpinion/prompt-library/issues/4))

### Changed

- Import onto an existing slug can now publish, in one case: when the
  template is an unfinished import, importing the same file again adds the
  missing versions, the history row and the live number, after checking by
  content hash that the stored versions match the file. A different file is
  refused with `promptlib_import_mismatch` and changes nothing. In 0.1.0 an
  import onto an existing slug only ever loaded the draft. `promptlib_imported`
  and the import result gain a third mode, `completed`; a listener that only
  expects `created` and `draft` will see it.
  ([#4](https://github.com/IndianOpinion/prompt-library/issues/4))

## [0.1.0] - 2026-11-14

### Added

- Prompt templates as a private post type with a plain-textarea editor, draft
  validation with part, line and column, a stale-draft check, autosave and
  revisions of the draft.
- A strict placeholder syntax (`{{ name }}`, `\{{` for a literal), typed
  variables (`string`, `text`, `integer`, `number`, `boolean`, `enum`, `list`,
  `json`) and per-variable escape modes (`plain`, `raw`, `line`, `json`,
  `fenced`).
- Immutable numbered versions with notes and content hashes, a live pointer,
  rollback, restore to draft, history and a line diff.
- The consumer contract: `promptlib_render()`, `promptlib_get()`,
  `promptlib_exists()`, `promptlib_check()`, `promptlib_register_consumer()`,
  `promptlib_register_default()`, `promptlib_api_version()`, and the
  soft-dependency filter `promptlib_render`.
- A test runner with Preview, Run and Compare, fixtures, a daily runs cap, a
  daily cost cap, a kill switch, a per-user lock and rate, and optional
  spend-meter integration with one pre-spend check per attempt.
- The `promptlib_model_gateway` filter, so a site can plug in its own model
  caller and run the test runner without llm-json-php.
- Export and import, a REST API (`prompt-library/v1`) and WP-CLI commands.
- Site Health tests, a personal data exporter and eraser, and uninstall that
  removes everything the plugin created.
