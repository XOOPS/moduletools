# Changelog

All notable changes to this project will be documented in this file.

The format is based on Keep a Changelog and this project follows Semantic Versioning where practical.

## [1.15.0] — 2027-01-01

- Modules without `admin/workspace.php` can use the shared administration, too. `MenuPages` makes the tabs from their
  `admin/menu.php`, `ModuleWorkspace::begin()` and `end()` put header and tabs around a page that exists already, and the
  search finds these modules. XOOPS 2.8 uses this for all older modules in the theme Modern.
- `Health` and `StartPage` come from the core of XOOPS. There they were `ModuleHealth` and `ModuleStartPage`.
  Recent activity also reads columns of the type `DATE`, and entries without a title no longer hide older ones.
- The styles, scripts and search can come from one file of the core, with the module in the address.
- Records: the field for a picture has three sources: a file from the computer, an address on the web (copied to this site,
  or loaded from there each time), and the image manager of the core. A picture can also be removed.
- Records: new preferences for modules, all in `StandardConfig`: the editor for administrators, the editor for members,
  tags (with the module Tag), and the admin theme of the module. What an editor for HTML writes is shown as HTML, with
  harmless tags only.
- Sample data: `with` in `config/testdata-map.yml` gives a field the value that goes with an earlier one, so that a picture
  fits the name of its record.
- Sample data: `date` takes times of the day as a third part, and `after` gives a time some minutes after an earlier field.
  So events begin at 19:30 instead of 20:51:03, and they have an end.
- Records: a module that gets its rights with an update, because an older version did not have them, starts with the
  same rights as after an installation. Before, only webmasters could read its pages.
- Classic look: lists have proper icons, lines and a button to add a record, and an editor no longer covers the fields
  below it in themes that set the height of table cells. In both looks, the icon to delete is red and the one to approve
  is green.
- Records: a class `Own\AfterUpdate` of the module runs after the tables were updated.
- Records: `ModuleHelper::TAGGED`, `describeTagged()` and `cleanTags()` connect records with the module Tag.
- The buttons of a page, for example "Add article", stand below the tabs at the start of the line, near the menu. They were
  at the far end of the line above the title.
- The windows for the search and for the shortcuts close with a click outside.
- The start page of every module shows the PHP and the XOOPS that it needs, from `min_php` and `min_xoops` in
  `xoops_version.php`.
- The buttons "Create it" and "Set the permission" for upload folders work on the page "Tools". Before, only modules that
  handled them in their `index.php` answered them.
- A module that starts the shared administration itself, without `admin/workspace.php`, gets its header only once in XOOPS 2.8.
- Public API 1.11.0 adds `Admin\MenuPages`, `Admin\Health`, `Admin\StartPage`, `begin()` and `end()` in
  `Admin\ModuleWorkspace`, `TAGGED`, `describeTagged()` and `cleanTags()` in `Records\ModuleHelper`, and
  `StandardConfig::SITE`.

## [1.14.1] — 2026-12-30

- The start page leaves out the box "Health" when a module has nothing to report there, and uses the whole width.

## [1.14.0] — 2026-12-28

- ModuleTools can be installed together with XMF 2.0, the version for XOOPS 4.0.

## [1.13.2] — 2026-12-27

- The About page and the update check find a module whose GitHub repository has a new owner or name.
- The About page and the update check look in the GitHub organization `XoopsModules`, where all modules are now. An author
  who works elsewhere names the repository in `xoops_version.php` with `module_github_repository`.
- The update check reads `module_github_repository` too, the name that the core and the About page use.

## [1.13.1] — 2026-12-27

- The counts for the order of the tabs are in the folder `admin-page-counts` of `xoops_data/data`, one file for each
  module. Files of earlier versions are moved there.

## [1.13.0] — 2026-12-27

- Add `Records`: administration pages, public pages, forms, checks and rights for modules that describe their tables in
  classes. Modules made by ModuleCreator use it instead of a copy of their own. See `docs/records.md`. Needs XOOPS 2.8.0
  and XMF 1.6.0; other classes keep their requirements.
- Add `Records\TableUpdate`: brings the tables of an installed module up to its SQL file. It adds tables, columns and
  indexes, copies the values of renamed columns, and never deletes a column.
- Public forms of `Records` accept only linked records and values that they offer to the person who fills them in.
- The public API of `Records` may still change until XOOPS 2.8.0 final.
- Add the catalog `records` with the texts that all these modules share.
- Public API 1.10.0 adds the namespace `Records`.
- The start page no longer lists all pages; the tabs do that.
- The start page shows "Key numbers" only when a module supplies some.
- Deleting or cloning a block in the block administration of a module shows its message again.
- Links that a module styles as buttons keep their own text color inside the workspace.

## [1.12.0] — 2026-12-23

- Compact the shared workspace header, tabs, table toolbar and desktop rows while preserving touch targets.
- Add opt-in server sorting and named action columns to resource lists, also by related names and available actions.
- Make the donation button stand out and the block administration fields compact.
- Share styling for legacy admin forms, tables and About pages, and link the Help tab to the overview.
- Render About from module metadata, with an optional donation form, source link and safe changelog.
- Give resource titles the available column space and expose the full text of compact cells.
- Add `Admin\ModuleWorkspace` to connect existing admin controllers, lists and Smarty views to the shared workspace.
- Allow multiplexed admin controllers to select their declared workspace tab.
- Show the permissions page of XMF 1.6.0 in the workspace colors. Modules that use this page require XMF 1.6.0 themselves.
- Add a shared workspace Tools page and allow dashboards to omit recent activity.
- Keep Classic administration forms and legacy tables within the viewport.
- Take the page-size and upload-folder labels from the language files, so that they can be translated.
- Allow resource-list actions with the optional `post` key to change data through a token-protected button.
- Public API 1.9.0 adds resource sorting and shared About and Help entry points.

## [1.11.0] — 2026-12-21

- Add the shared module admin workspace, localized resource lists, admin preferences, and command search.
- Share schema comparison controls, SQL previews and the Developer tools preference across admin pages.
- Public API 1.8.0 adds Admin Workspace, ResourceList, response helpers, and schema comparison helpers. Consumers using these additions should request API 1.8.0.
- Load new ModuleTools classes after a folder replacement on XOOPS 2.7.5, including through linked vendor directories. Composer's class map retains precedence.

- Add review-first dashboard activity rows and keep About and Help visible at the end of the workspace tabs.
- Allow `ResourceList` rows to override shared action names with the optional `actionLabels` key.
- Keep resource-list bulk selections and filter routes scoped to the right list, and resolve search links in the supplying module.
- Honor weak and quoted ETags for conditional responses and omit bodies from HTTP 205 responses.

## [1.10.0] — 2026-12-20

### Added

- Add `Common\AdminPagination` for persistent per-list page sizes and offset pagination in module administration.
- Add `Common\ConfiguredUploadFolders` to display and manage declared upload directories through the administrator controls.
- Add `Common\SampleDataAdmin` to dispatch the standard sample-data operations and dashboard visibility controls.
- Expose shared sample-data labels, storage-engine messages and webmaster checks through `Common\SampleDataAdmin`.

### Fixed

- Preserve action query parameters when navigating admin lists or changing page size.
- Submit sample-data confirmations to the current admin script.

### Compatibility

- Public API 1.6.0 adds the admin and sample-data helpers.
- Admin pagination links use `xoops/smartyextensions` 2.0+ when installed.

## [1.9.3] — 2026-12-20

### Fixed

- Count records by their first letter in the letter index while respecting the caller's filters, including on tables with a `letter` column.
- Preserve grouping in admin object tables when filters are active.
- Write an index guard into exported sample sets and show where exports are stored.

## [1.9.2] — 2026-12-19

### Fixed

- Render the letter choice bar with Smarty 4, which XOOPS 2.7.5 ships. `LetterChoice` referred to the Smarty 5 class `\Smarty\Smarty` and stopped the page with a fatal error.
- Add a test that keeps Smarty 5-only class names out of the library.

## [1.9.1] — 2026-12-18

### Fixed

- Explain why a referenced upload stopped sample export and record the source and destination in the XOOPS debug log. Missing files still stop export.
- Use compact sample controls for links, form submissions and confirmations, including right-to-left layouts. Correct the English Show and Hide labels.
- Add the request token to the optional links that import or export a sample with its images.
- Keep the debug log entry for a stopped export on one line.

## [1.9.0] — 2026-12-17

### Added

- Select sample sets by language and label. The export manifest records the module version, creation time and row counts by table. Named sets can include declared uploads. Import warns about version differences and still accepts older sets.
- Delete a local export only when its receipt matches and its files are unchanged. Shipped sets are protected.
- Generate seeded test data from a format 1 field map with optional `fakerphp/faker`. Both button renderers require Faker and a valid map. Generated email addresses use `example.invalid`.
- Add rows or confirm Replace separately after reviewing the affected tables and rollback limits. Generation checks locale and schema support, refuses unsafe replacements and shares the module lock with imports and clears.

### Fixed

- Capture and verify referenced uploads before closing the export snapshot. Publish only after the snapshot or read locks close successfully.
- Verify confirmed fixtures and named uploads again under the module lock. Copy required files before changing rows.
- Create the receipt directory on first export and let administrators retry interrupted cleanup from the data sets page.
- Check incoming foreign keys before offering Replace and stop if a storage engine changes after confirmation.
- Check every replacement target for cascading deletes before clearing any table, including direct generator calls.
- Recognize escaped YAML keys and keep punctuation in plain scalar values from masking duplicate keys.
- Check provider types, unique values, email capacity and multibyte text limits before writing sample data.
- Validate DECIMAL precision, scale and sign for integer and quoted decimal literals and choices. Require quotes for fractional values.
- Limit fixed tables to 1,000 rows each and check the combined limit of 10,000 unique and email values before planning.
- Ask the database to compare bounded batches of Add candidates using the target column's collation. Reserve email addresses separately for each column.
- The new RowWriterInterface requires assertNoDeleteCascade and availableValues. ColumnInfo accepts optional collation metadata.
- Allow first exports without an existing testdata directory, preserve fixture filename case and keep interrupted deletions out of the selector.
- Accept dotted upload names in named sets and discard the export receipt if publication fails.
- Escape form errors once and defer the selector and styles until the admin page renders.
- Preserve SQL column modifiers after multibyte defaults in the consumer bridge generator.

### Compatibility

- API 1.4.0 adds sample selection and generation. Existing consumers remain supported.
- Require `xoops/xmf` ^1.4.2 to preserve multibyte text when reading wrapped YAML.

## [1.8.2] — 2026-12-15

### Fixed

- Keep the database connection open and avoid starting a new transaction when finishing a sample import, clear or export, even with nondefault `completion_type` settings.
- Serialize sample imports and clears per module. Report incomplete foreign key checks and invalid permission rows in mixed fixtures.
- Support an external copy listener and manual link copying in social bookmarks.

## [1.8.1] — 2026-12-15

### Changed

- Allow `xoops/helpers` ^2.0 alongside ^1.2. Existing 1.x installations can keep their current major version.

## [1.8.0] — 2026-12-13

### Changed
- **Requires `xoops/helpers` ^1.2 and `xoops/xmf` ^1.4** (were ^1.1 and ^1.3.3), for the helpers and
  XMF classes this release delegates to (`Xmf\Highlighter::applyPlainText()`,
  `Xmf\Permissions\GroupPermissionSynchronizer` are new in XMF 1.4). `xoops/smartyextensions` is
  suggested for its `render_pagination` template plugin.
- `Admin\Export::render()` writes the columns in the order of the `$fields` list given to the
  constructor, a field listed twice once, and skips names the object does not have. It followed the
  object's field order. The names in `$fields` are compared with the field names as strings; 1.7.4
  compared them strictly, type included.
- `Admin\Export` CSV cells go through helpers' `Str::escapeCsvCell()`. A cell whose first
  character after leading ASCII white space is `=`, `+`, `-` or `@` now gets the `'` prefix too
  (`" =1+2"`); 1.7.4 looked at the first character only. A value that starts with `-` and is
  numeric is still left alone.
- `Bootstrap::checkRuntime()` / `assertRuntime()` and `Module\Dependency::checkModule()` /
  `requireModule()` drop a pre-release suffix (`-alpha`, `-beta`, `-rc`, with an optional number)
  only where it ends the version: `1.0-rc1-hotfix` is compared as it is, no longer as `1.0-hotfix`.
  Both classes now share one normalizer.
- `Common\Breadcrumb::render()` uses the package's own
  `resources/templates/moduletools_common_breadcrumb.tpl` when the module registers no template of
  the name it was given (default `<dirname>_common_breadcrumb.tpl`), instead of failing with `Unable
  to load 'db:…'`. A template object without `templateExists()` always gets the package template.
- `Common\LetterChoice::render()` uses the package's
  `resources/templates/moduletools_letterschoice.tpl` when the module registers no
  `<dirname>_letterschoice.tpl`, instead of failing. Without a `$url`, the constructor reads
  `SCRIPT_NAME` through `Xmf\Request` (filtered, and `''` with no warning when the server sets
  none).
- `Common\Output::metaKeywords()` and `metaDescription()` without a theme object assign
  `xoops_meta_keywords` and `xoops_meta_description`, the variables core and the themes read. They
  assigned `xoops_metaKeywords` and `xoops_metaDescription`, which nothing reads.
- `Common\Output::navigationTarget()` returns the fallback for an `http(s)` URL that is not valid
  (helpers' `Str::isHttpUrl()`) or holds a backslash, a space or a control character. It returned
  any string that began with `http://` or `https://`. `localPath()` keeps its rules; both now
  delegate to helpers' `Service\Url`.
- `Admin\ObjectController` redirects after a save or a deletion through helpers'
  `Url::onSiteTarget()`. A target, local or absolute, whose path (the part before any `?` or `#`)
  holds an encoded slash or backslash (`%2f`, `%5c`, any case), or that starts or ends with a
  space, gives the script's own path. Otherwise a local path is kept, as before. An absolute URL is
  kept when its scheme,
  host and port are `XOOPS_URL`'s and its path, after `.` and `..` segments are resolved, is the
  site's path or lies under it; the path is compared case-sensitively, where 1.7.4 compared the
  whole URL prefix case-insensitively. `XOOPS_URL` without a trailing slash is now kept, and a URL
  with user information is refused. Any other target gives the script's own path.
- `Admin\ObjectController`, `Admin\ObjectTable`, `Admin\SingleView` and `Form\ObjectFormBuilder`
  read `SCRIPT_NAME` through `Xmf\Request::getString()` instead of `xoops_getenv()`, so markup in it
  is removed.
- `Common\Highlighter::highlight()` delegates to `Xmf\Highlighter::applyPlainText()`: text that is
  not valid UTF-8 is highlighted too (it was returned escaped, without marks), and the terms are
  deduplicated case-insensitively (without the mbstring extension, only ASCII case variants count
  as one term) and at most 32 of them used, the longest first. In valid UTF-8
  text, length counts characters, and a term that is not valid UTF-8 is left out. In other text,
  length counts bytes, only ASCII letters match case-insensitively, and a match never splits a
  valid UTF-8 character.
- `Common\PaginationState` takes a limit of 0 or less as one item per page; it used 20. Its
  arithmetic is now helpers' `Utility\Pagination`, in integers, so very large item counts give the
  right number of pages; `limitClause()` stays here.
- **Directory and file modes.** `Common\DirectoryChecker::getDirectoryStatus()`,
  `createDirectory()`, `setDirectoryPermissions()` and `Common\FileChecker::setFilePermissions()`
  take any mode from 0 to 0777, as an int or as an octal string of one to four digits (`'755'`,
  `'0700'`), and `DirectoryChecker::handleRequest()` any such mode as the posted string; they
  refuse any other value (false; `handleRequest()` redirects with its "cannot be created" or
  "cannot be set" message, after the webmaster and token checks). They accepted only 0644, 0664,
  0755 and 0775 and used 0755 (files: 0644) for anything else. So 0777 and 0700 are now applied as
  given, and a decimal int such as `755` is refused instead of becoming 0755. `createDirectory()`
  keeps each level it creates writable for its owner until the next level exists, then sets each to
  the mode with `chmod()`, deepest first, so the process umask does not narrow it and a mode such
  as 0555 works for a nested path. Only levels the call created are changed. When a level cannot
  be created or its mode cannot be set, the levels the call created are removed, or given the mode
  where they cannot be removed. `getDirectoryStatus()` compares the mode bits, so 0000
  matches, offers no "Set the permission" button for a directory that already has the mode, and
  shows a directory that has a read-only mode it asks for as available.
- `Common\DirectoryChecker::handleRequest()` ignores a request whose `op`, `path` or `mode` field is
  not a string, instead of casting an array to `"Array"` with a warning. A form posts strings; a
  mode that code puts into `$_POST` as an int is ignored too.
- `Common\DirectoryChecker` and `Common\FileChecker` check that a path stays inside its allowed base
  through helpers' `Filesystem::isWithin()`: the base must be an existing directory, and a path
  through a dangling link is refused.
- `Common\SysUtility::rcopy()` and `rmove()`, and the sample folders that
  `Module\Installer::copyTestFolders()` and `TestdataSample::loadData()` copy, use helpers' strict
  directory copy: the source tree is checked first, so a link or junction anywhere in it fails the
  copy before any file is written. 1.7.4 stopped at the link, after copying the entries before it.
- `Common\SysUtility::prepareFolder()` delegates to `createFolder()`, so a `Stringable` path is
  accepted.
- `Common\Cloner::clone()` and the recursive copies of `Common\FilesManagement` (`recurseCopy()`,
  `xcopy()`, `rcopy()`, `rmove()`), which refuse a target inside the source or the reverse, read a
  backslash as part of a name on Linux and macOS, where it is not a separator; only on Windows is it
  taken as `/`. 1.7.4 took it as `/` everywhere, so on Linux it refused to copy or clone `mod` into
  a sibling folder named `mod\x`.
- `Common\TestdataButtons::hideButtons()`, `showButtons()` and `setSampleButtonConfig()` redirect
  through the module helper's `redirect()`, so a helper that overrides it is used. The button
  labels fall back to English when the package catalog is not loaded; they stopped with a fatal
  error.
- `Common\ModuleFeedback::getFormFeedback()` and `Common\SysUtility::getServerStats()` take a label
  the module does not define from the package catalog of the site language, loaded when needed,
  else English; they loaded the package's English catalog.
- `Admin\ObjectController`, `Admin\ObjectTable`, `Admin\SingleView` and `Form\ObjectFormBuilder` no
  longer fall back to `$_ENV['SCRIPT_NAME']` when the server sets none (`xoops_getenv()` did).
- `Permission\ItemPermission::replace()` goes through XMF's `GroupPermissionSynchronizer`. It writes
  nothing when the item already has exactly the requested groups. Otherwise it grants the missing
  groups first, then rewrites the item, in ascending group id order. When granting the missing
  groups or the delete fails, it reads the grants again. If they are still the previous ones, it
  leaves them alone (`RESTORED` after a failed grant, `NOT_REMOVED` after a failed delete).
  Otherwise it tries to put them back. When a grant fails after the delete, it puts the previous
  grants back directly. It returns false in every one of these cases. `RESTORE_FAILED` means that
  read or the restore failed, and the item may lack grants or hold extra ones. A gateway call that
  throws counts as a failed call. The
  permission name must match `[A-Za-z][A-Za-z0-9_]{0,63}` exactly; a trailing line break is
  refused too.
  With `XoopsPermissionGateway` the item holds a named lock on the handler's connection while it is
  rewritten, which keeps out other writers that take the same lock, and nothing is written (false)
  when the current grants cannot be read or the lock is not acquired.
- `Common\Blocksadmin` saves block read permissions through `ItemPermission` (system module). A
  failed save stops with an error, once the whole request has been processed, instead of reporting
  success: "the previous permissions were kept" when the failing blocks' grants were put back and no
  other block got new grants; "Some block permissions were saved and others could not be" when
  `orderBlock()` saved new grants for other blocks of the list; "Check the block permissions" when a
  block's previous grants could not be put back. What was saved stays saved: the block's settings
  and module links, and in `orderBlock()` the other blocks of the list, before and after the
  failing one. It ran `DELETE` and `INSERT` statements without checking them.
- `Common\Blocksadmin::deleteBlock()` removes the block's read grants through the core permission
  handler instead of a `DELETE` on the database connection given to `Blocksadmin`, and says when
  they could not be removed ("Check the block permissions") instead of reporting success.
- `Common\Blocksadmin` labels use the module's `_CO_<DIRNAME>_*` constant, else the package's
  `_CO_MTOOLS_*` text, else English. A module without its own constant stopped with a fatal error.
  The four permission-failure messages (not saved, not saved and not restored, saved in part, and
  block deleted without its grants) use the package text only.
  The icon `src` attributes are quoted and escaped.
- **Sample data.** `Common\TestdataSample::loadData()` replaces the module's tables and, when the
  module ships a `group_permission.yml` with valid grants of one module, its grants, with `DELETE`
  and `INSERT`; it truncated the tables. When every table written is InnoDB this runs in one transaction: a failure after the
  first write is rolled back, and the message says so (when the rollback cannot be confirmed,
  also when the `ROLLBACK` itself throws, it says to check the tables against the backup). When one is not (on a stock XOOPS site
  `group_permission` is MyISAM), or its storage engine cannot be read, it runs without a
  transaction and the message says that a failure could not have been rolled back; a failure after
  the first write is reported as not rolled back, with the tables that may be partly replaced.
  Before the first write it stops, changing nothing, when a module table's fixture is missing, is a
  link that leads outside the sample folder, or is not a list of rows, a row of a module table names
  a column the table does not have or holds `null` for a `NOT NULL` column (other than an
  AUTO_INCREMENT column, which MySQL fills in) or names a generated column, a row leaves out a
  `NOT NULL` column that has no default (and is not AUTO_INCREMENT, generated or `ENUM`), whatever
  the server's SQL mode, the columns of a table
  cannot be read completely, a foreign key of another table that the account can see would
  cascade or set NULL on delete, the module's grants name an item that was not locked when the
  import began, or, in a transaction, a table's storage engine is no longer InnoDB (or can no
  longer be read) when it is read again under the lock; the grants are held by a named lock per
  item while they are replaced. A fixture's rows may be keyed by any integers (`1`, `3`, `7`): they
  are taken in file order and the keys ignored; a fixture with other keys is refused. The keys of
  the module's `tables` list are ignored too. A YAML `null` is written as SQL `NULL` and `true` /
  `false` as `1` / `0`; 1.7.4 wrote `''` for `null` and `false`. The tables' AUTO_INCREMENT
  counters keep their values; 1.7.4's `TRUNCATE` reset them.
- Sample data needs no global privilege: the rights a site's own database account has on its
  database are enough. The storage engine comes from `information_schema.TABLES`, else
  `SHOW TABLE STATUS`; the foreign keys of an InnoDB table from the InnoDB catalog
  (`INNODB_TABLES`/`INNODB_FOREIGN`, which need the PROCESS privilege and also show child tables in
  schemas the account cannot see), else `information_schema.REFERENTIAL_CONSTRAINTS` (the child
  tables the account can see). An engine or foreign keys that cannot be read (the query fails, or
  its result row cannot be fetched) are reported in the message instead of refusing the import.
  An unreadable engine means no transaction; foreign keys
  that cannot be read leave the transaction in place, because an InnoDB cascade inside it is rolled
  back with it. The engine check under the lock described above still refuses.
  Known limits: without PROCESS, a cascade from a table the account has no privilege on (for
  instance in another database) goes unnoticed. Triggers are not checked: delete and insert triggers on the tables written run as
  usual (and delete triggers now fire on module tables, which 1.7.4's `TRUNCATE` did not), and what
  a trigger writes to a table that is not InnoDB is not rolled back. Without a transaction (a stock
  `group_permission` is MyISAM), the check that the module's grants name only locked items runs
  once, just before the module's grants are deleted: a grant that another writer adds in between,
  for an item the import did not lock, is deleted with them; and nothing keeps two imports or
  clears of the same module from interleaving: run one at a time.
- `Common\TestdataSample::loadData()` without a `group_permission.yml` leaves the module's grants
  as they are; it deleted them and inserted none. A permission row is skipped and counted, instead
  of stopping the import or failing its insert, when it is not a map of column names to scalar
  values, or has no name, a group id below 1, a negative item id, a module id that is not a
  positive integer, a column `group_permission` does not have, or a value outside its column's
  range (integer range, `VARCHAR` length, NULL in a `NOT NULL` column), or leaves out a column
  the import refuses to leave out (see above; `gperm_modid` is filled in). The message gives their
  number; `gperm_id` is dropped from every row first. A `group_permission.yml`
  with no rows (also an empty file) or no valid grant is skipped: the module's tables are
  imported, its grants left as they are, and the message says so, with the number of invalid
  rows. One whose valid grants name more than one module id is skipped the same way, and its rows
  are not counted; invalid rows do not count toward that. A grant without `gperm_modid` is valid:
  the one-module check compares only the module ids the grants name, and every imported grant gets
  the importing module's id, so a file whose grants all lack it is imported.
- `Common\TestdataSample::clearData()` follows the same transaction rule and still leaves the
  permissions alone. It deletes the rows instead of truncating the tables, so AUTO_INCREMENT
  counters keep their values. `loadData()` and `clearData()` also require the user to be an
  administrator of the module, besides the request token.
- `Common\TestdataSample::loadData()` and `clearData()` stop with a message, changing nothing, when
  the helper's module is not the installed module of that directory name, its id is not a positive
  integer, or its `tables` list is not a list of table names: a name that is not one, a name that
  PHP turns into an integer array key (`42`), a name listed
  twice (in any letter case), and `group_permission`, which `group_permission.yml` covers, are
  refused. `loadData()` also needs the core group permission handler, with or without a permission
  file. Both show their result through the module helper's `redirect()` when it has one, else
  through `redirect_header()`, which they called directly.
- `Common\TestdataSample::saveData()` reads the module's tables and its grants from one consistent
  snapshot, or, when one of them is not InnoDB (a stock `group_permission` is MyISAM), under read
  locks on all of them together, which needs the `LOCK TABLES` privilege; 1.7.4 read them one after
  the other through XMF `TableLoad`. It writes them to a `.partial-…` folder of the module's
  `testdata/<language>` folder, which must stay inside the module, and renames it to
  `Exports-<date>-<random>` only when every file is complete; a failed export removes its
  `.partial-…` folder (or names it when it cannot be removed), and the message gives the reason
  instead of a success message. A fixture
  larger than 2 MiB fails the export. It also requires the user to be an administrator of the
  module, as `loadData()` does. Generated columns are left out of a table's fixture, as an import
  cannot write them. An export folder holds only the YAML files (1.7.4 added an
  `index.html`). The success message is the export's; it showed the import message.
- The import, clear and export messages of `Common\TestdataSample` (and the notes added to them)
  use the module's `_CO_<DIRNAME>_*` constant, else the package's `_CO_MTOOLS_*` text, else
  English. A module without `_CO_<DIRNAME>_LOAD_SAMPLEDATA_SUCCESS` or `_CLEAR_SAMPLEDATA_OK`
  stopped with a fatal error. The `exportSchema()` message uses the package text only, and the
  reason a refusal or failure of the import, clear or export itself gives (a missing fixture, an
  unknown column, a cascade, a failure after the first write) is shown in English. When folders could not
  be copied after an import, the message lists the tables already replaced and the files written.
- `Common\TestdataSample::exportSchema()` checks the request as the other actions do and redirects
  with "Exporting the database schema is not available."; it showed an empty page.
- `Common\SocialBookmarks::render()` puts no `style` or event handler attributes on the links except
  each network's color. Every bar carries one `<style>` block and one `<script>` that adds a single
  click listener per page, so each bar works whichever bars of the request are shown. The copy link
  carries `data-mtools-copy` (was `data-url` with an `onclick` attribute), and every link the
  classes `mtools-share mtools-share-<network>`. The share URLs come from helpers' `Url::share()`:
  a URL that is not `http(s)` gives empty share links and a copy link without `data-mtools-copy`,
  which copies nothing, and the WhatsApp text has no leading space when the title is empty. Under a
  Content-Security-Policy that blocks inline scripts the share links work, but the copy link copies
  nothing unless the policy allows the inline script.
- `Common\UpdateChecker::checkVerModule()` returns null when the helper's module is not installed
  and no repository is given. It guessed the repository from the library's own folder name and
  compared against version 0.0.0.
- `ConsumerBridgeGenerator` creates the module's bridge directories with mode 0755; it used 0777.
- `Bootstrap::VERSION` is 1.8.0 and `Bootstrap::API_VERSION` 1.3.0, for
  `ItemPermission::replaceWithOutcome()` and `Export::setOutputMethods()`. A module that calls them
  asks for `minimumApiVersion: '1.3.0'`.

### Deprecated
- `Admin\Export::setOuptutMethods()`: use `setOutputMethods()`. The old name logs a deprecation
  through the XOOPS logger and stores the map as before, unchecked: `render()` ignores entries for
  fields it does not export and method names that are not strings.
- `Common\TestdataSample::exportSchema()`, which was never implemented.

### Added
- `Admin\Export::setOutputMethods()`, the correctly spelled `setOuptutMethods()`. It throws
  `\InvalidArgumentException`, keeping the previous map, for a key that is not a field of the
  handler's object (`create(false)`), or, when the constructor was given a `$fields` list, is not in
  that list, and for a method name that is not a string. A field hidden with
  `setNotDisplayFields()` is accepted, and whether the object has the method is not checked
  (`render()` prints the stored value when it has not).
- `Permission\ItemPermission::replaceWithOutcome()`: `replace()` that returns one of the outcome
  constants of XMF's `GroupPermissionSynchronizer` (`UNCHANGED`, `REPLACED`, `NOT_REMOVED`,
  `RESTORED`, `RESTORE_FAILED`, `READ_FAILED`, `LOCK_TIMEOUT`).

## [1.7.4] — 2026-11-21

### Fixed
- `Common\Breadcrumb` created without a module name (`new Breadcrumb()`) uses the module being
  served. It used to take the library's own folder name, so the page failed with
  `Unable to load 'db:moduletools_common_breadcrumb.tpl'`. A module name of `0` counts as a
  given name; it used to be taken as none.

## [1.7.3] — 2026-11-21

### Fixed
- `Common\Paginator::processQuery()` returns no query for a query string that holds a raw NUL
  byte. `parse_str()` cut the string at the NUL up to PHP 8.5 and throws a `ValueError` as of
  PHP 8.6.
- `Common\Blocksadmin` and `Common\Db::cloneRecord()` / `enumerate()` throw a `\RuntimeException`
  when a query fails, as `Db::queryAndCheck()` does, instead of raising it with
  `trigger_error(E_USER_ERROR)`, which PHP 8.4 deprecated. On a XOOPS site the request stops with
  the error page as before; a caller can now catch the failure. **Changed** for code that runs
  with an error handler that returns from `E_USER_ERROR` (a command-line script, a test): the
  method no longer carries on after the failed query.
- `Common\Db::fieldExists()`, `cloneRecord()` and `enumerate()` refuse a table or column name
  that ends in a line feed. `fieldExists()` still takes a table name in backticks.
- `Module\Installer::copyTestFolders()` and `Common\TestdataSample::loadData()` skip a configured
  sample folder that the module does not ship. Installing such a module used to raise
  `Warning: Test data folder "…/testdata/uploads" was not copied to "…"`, and "Import Sample
  Data" reported the folder as not copied. A source is skipped only when a readable parent folder
  confirms it is absent; a folder that exists and cannot be copied, a file in its place, and a
  path the copier refuses are reported as before.

## [1.7.2] — 2026-11-18

1.7.2 replaces the copy of 1.5.0 that the XOOPS 2.8 tree carried: it contains every change that
copy had made, so 2.8 can require the published package.

### Fixed
- `Common\Blocksadmin` keeps a block title that is stored as a language key (`_MI_*`). Saving the
  order form, the edit form or a clone without touching the title used to replace the key with
  the text it displayed, so the title stopped following the site language. The check depended on
  a class, `Xmf\I18n\LabelResolver`, that no XMF release contains. On XOOPS 2.8 the title now goes
  through `XoopsBlock::setTitle()`; on XOOPS 2.7.5, which translates keys for display but has no
  setter, a title that comes back exactly as it was shown is left as stored.
- `Common\Blocksadmin` loads `class/xoopsblock.php` itself. A module's `admin/blocksadmin.php`
  that did not load it failed with `Class "XoopsBlock" not found`, because core loads that class
  on front pages only.

### Changed
- **Requires `xoops/helpers` ^1.1 and `xoops/xmf` ^1.3.3** (were ^1.0 and ^1.3), so Composer can
  no longer install releases without their security fixes. With helpers 1.0,
  `Filesystem::deleteDirectory()` emptied the target of a linked root, and `Cloner` and
  `FilesManagement` delete through it. XMF 1.3.2 fixes `FilterInput` (GHSA-8j4x-8r8r-5jgw,
  GHSA-pf53-59r5-mhjv) and 1.3.3 fixes `proxy_env` IP spoofing.
- `ConsumerBridgeGenerator` adds a comment to each generated file that depends on `Xmf\Bridge`
  (`*Schema`, `*Repository`, `Bridged*Handler`, `SqlBridgeRepository`) saying it requires
  `xoops/xmf` ^2.0.
  ModuleTools itself still runs on XMF 1.3.

## [1.7.1] — 2026-11-14

1.7.1 is the first release with the changes below. The `v1.7.0` tag was first created on the
1.6.0 commit and Packagist kept that copy, so 1.7.0 is withdrawn: do not require `1.7.0`.

Known issue: the `v1.7.1` tag was created before this entry was merged, so its
`Bootstrap::VERSION` still reports `1.7.0`. Check `Bootstrap::API_VERSION` (`1.2.0`) through
`ConsumerRuntime::guard()` rather than a minimum module version of `1.7.1`. The next release
corrects the constant.

### Changed
- **Requires PHP 8.2+** (was 8.4), so XOOPS 2.7.x can bundle the library. Typed class constants,
  `new Foo()->bar()` without parentheses and `array_all()` are replaced by their PHP 8.2 forms.
  Constant values, method signatures and the public API (still 1.2.0) are unchanged. Loops that
  replaced `array_all()` still stop at the first failure: `ItemPermission` stops adding groups,
  `FilesManagement` stops copying, and upload checks stop at the first rejected check.
- Rector targets PHP 8.2, PHPStan analyses as PHP 8.2, and CI runs on PHP 8.2–8.5.
- The README and guides name XOOPS 2.7.5+ as a bundling platform; the separate mTools module is
  only needed on XOOPS 2.7.0–2.7.4.

## [1.6.0] — 2026-11-02

### Changed
- `Admin\ObjectController::storeFromDefaultForm()` and `storeSmartObject()` take an optional
  `$userSide` flag (`storeSmartObject()` also takes `$authorize`). On a public page authorization is
  mandatory: without an `$authorize` callback it falls back to `DynamicObject::accessGranted('add'|'edit')`
  and otherwise refuses, and the handler's item permissions are never rewritten from the POST body.
- `Common\TestdataSample` shows an administrator the token error instead of `_NOPERM` when the
  token is missing, used or expired. A consumer `testdata/index.php` must not call
  `$xoopsSecurity->check()` before delegating: that consumes the one-time token and the library's
  own check then refuses every load, save and clear.
- `Common\DirectoryChecker::handleRequest()` and `Common\Cloner` require a webmaster (Webmasters
  group). `XoopsUser::isAdmin()` without an id only checks the current module, so a module admin
  could create or chmod another module's directories, or write a new module tree. A base path the
  page passes does not change this: a shared base such as `XOOPS_UPLOAD_PATH` holds every module.

### Fixed
- `Common\TestdataButtons` appends the token with a raw `&`: `ModuleAdmin::renderButton()` escapes the
  link, so `&amp;` arrived as an `amp;XOOPS_TOKEN_REQUEST` parameter and every sample-data token
  check failed.
- `Common\Text::truncateHtml()` matches closing tags case-insensitively (`<B>…</B>` no longer gets an
  extra `</b>`), keeps open tags on a stack instead of `array_unshift()`, and excerpts plain text when
  the input has more than 2000 tags. That excerpt keeps block elements apart, counts an entity as one
  character and is HTML-escaped; a `>` inside a quoted attribute no longer ends the tag.
- The extra `XOBJ_DTYPE_*` constants core does not define (`FILE`, `IMAGE`, `CURRENCY`, …) are defined in
  `src/data_types.php` through Composer's `files` autoload instead of in `DynamicObject.php`, so a plain
  `XoopsObject` (and `Form\ObjectFormBuilder`) can use them before `DynamicObject` is loaded instead of
  failing with an undefined constant. `XOBJ_DTYPE_FLOAT` stays a late fallback: core 2.7 defines it as 13.
- `Common\TestdataSample::loadData()` reports which sample folders could not be copied instead of
  showing the success message.

### Security
- `SysUtility::deleteDirectory()`, `rrmdir()`, `rmove()` and `rcopy()` require membership in the
  webmaster group (`XOOPS_GROUP_ADMIN`). `XoopsUser::isAdmin()` tested the current module, so a
  module-only administrator passed. Sample-data folder copying now needs a webmaster.
- `Admin\ObjectController` accepts an upload only for a writable field declared as FILE/IMAGE (or with a
  `file`/`image`/`richfile` control), checked before the file is stored. Read-only, hidden and other
  fields can no longer be overwritten with an uploaded filename. A refused upload is reported as an
  object error, so the save fails instead of dropping the file. Every upload, including core's size,
  dimension and type checks and its image-content-versus-extension test, is checked before any file is moved, so a refused file no longer leaves
  another field's file behind; two files for one field (`photo` and `upload_photo`) are refused. A plain `XoopsObject` declares an upload
  field with `$this->vars['photo']['custom_type'] = XOBJ_DTYPE_IMAGE;` (or `XOBJ_DTYPE_FILE`).
- `Common\Resizer` refuses images over 50 megapixels (source or target box) before decoding, and cover
  mode crops then resamples once instead of allocating an enlarged intermediate canvas.
- `Common\Cloner::clone()` resolves the source path first: `quotes/.` cloned into itself and replaced
  every `.` in the copied files. A symlinked module still clones beside the link, under the link's name;
  containment is checked on the resolved paths (case-insensitively on Windows) and again on the
  directory actually created, so a link or junction chain cannot place the clone inside its source.
- `Permission\ItemPermission::isGranted()` with item id 0 requires a grant on item 0 itself (webmasters
  still pass). Core `checkRight()` drops the item filter for id 0, so a grant on any item answered true;
  `ObjectController` checks `add` for a new object this way.
- `Common\Paginator` link targets must be `http(s)://` or a local path; anything else (`javascript:`,
  `data:`, `//host`) falls back to the current script.
- `SysUtility::recurseCopy()`, `xcopy()`, `rcopy()` and `rmove()` no longer use helpers'
  `Filesystem::copyDirectory()`, which followed nested links and re-copied a destination inside its
  source. A link or Windows junction at any depth, in the source or already in the destination, fails
  the copy (`rmove()`
  keeps its source), including a linked source or destination spelled with a trailing `/` or `/.`.
  A destination inside the source, or one containing it, is refused.
- `Common\Resizer` accepts only PNG, JPEG, GIF and WebP by magic bytes before `getimagesize()`, which
  inflates compressed SWF in memory. `Common\Cloner::createLogo()` refuses a logo over 1 megapixel
  before decoding it.
- `DirectoryChecker::createDirectory()` validates the path once and creates at most 32 new levels
  iteratively; each level re-validated the whole remaining ancestry before.
- `Common\Text::truncateHtml()` counts each span between entities once instead of re-measuring the
  whole prefix per entity (quadratic on entity-heavy input).
- `Common\Text::truncateHtml()` classifies void and self-closing tags with string checks instead of a
  regex that backtracked quadratically on long whitespace runs (a 2.8 MB excerpt took 1.3 s, 22 s
  without PCRE JIT). `< br >` is no longer closed with `</br>`, and the HTML5 void elements `embed`,
  `source`, `track` and `wbr` are recognised.
- `Common\Text::truncateHtml()` tag-flood fallback: an unquoted `<` now ends a block-tag candidate, so
  a run of unterminated candidates (`<p <p <p …">`) is no longer rescanned by every failed attempt
  (quadratic: 350 ms at 60 KB).
- `Common\Text::truncateHtml()` splits tags from text in one forward pass that stops at the excerpt
  length. The old regex searched the whole remaining text for every `<` with no later `>` (a 900 KB
  tail took 33 s, 50 s without PCRE JIT), and past PCRE's backtrack limit it cut the excerpt short.
- `FileChecker::copyFile()` and `setFilePermissions()` refuse a path through a dangling link: its
  existing parent was checked against the base while the write followed the link outside it.
- The recursive copies open each file once and require the handle to be the regular file that was
  checked (device and inode), so an entry swapped for a link after the check is not copied; each
  destination file is unlinked and created exclusively, so a link planted there is never written through. A
  directory swapped mid-copy is not covered: source trees must not be writable by lower-trust users.
- `Common\Resizer` and `Cloner::createLogo()` refuse a PNG whose compressed metadata (zTXt, compressed
  iTXt, iCCP) exceeds 64 KiB, or that ends before IEND; libpng inflates metadata before the pixel
  budget applies.
- `Admin\ObjectTable` intro buttons accept only `http(s)://` or local targets, through the new
  `Common\Output::navigationTarget()` (also used by `Paginator`).
- `Admin\SingleView` skips fields hidden with `hideFieldFromSingleView()` even when a row is registered.

### Development
- Requires `xoops/rector-xoops` 1.0.0-alpha2, which no longer configures the rules Rector 2.8
  deprecated; the temporary `rector/rector` <2.8 and `phpstan/phpstan` <2.3 caps are lifted
  (`rector/rector` ^2.4, as rector-xoops requires).

## [1.5.0] — 2026-07-21

### Changed
- `Common\ObjectTree::makeSelBox()` preserves its 1.x options-array result and delegates to
  `makeOptionsArray()`. Use core's `XoopsObjectTree` for HTML select rendering.
- `Form\ObjectFormBuilder::build()` / `Object\DynamicObject::getForm()`: `$cancelAction` is now a
  local URL (or `history.back()`), emitted as a fixed `location.href = "..."` assignment. It is no
  longer executed as a JavaScript statement; a scheme, host or control character falls back to
  the current script.
- **Requires PHP 8.4+** (was 8.2). Rector PHP 8.4 + `xoops/rector-xoops` sets applied across `src/`
  (readonly value objects, constructor promotion, first-class callables, typed class constants).
- `xoops/xmf` constraint widened to `^1.3` — every XMF API the library calls exists in 1.3.1;
  XOOPS 2.8 sites still receive their bundled 1.5.
- `Common\LetterChoice` disables Smarty caching via `setCaching(\Smarty\Smarty::CACHING_OFF)`
  instead of writing the `$caching` property (Smarty 5).
- `Common\UpdateChecker::checkVerModule()` takes an optional `$repository` ("owner/repo") and
  honours a `github_repo` module-manifest entry before falling back to `XoopsModules25x/{dirname}`.
- `Common\ModuleFeedback` labels resolve `_CO_<MODULE>_*` consumer constants before the package
  catalog; `Common\ServerStats` loads the package catalog via `PackageLanguage` instead of the
  mTools module.
- `Common\Cloner::clone()` now throws `RuntimeException` on any unreadable/uncopyable entry
  instead of silently returning a partial clone.
- `Common\Cloner::isValidDirname()` accepts letters, digits and underscore only: a hyphen became a
  `namespace XoopsModules\My-news;` in the clone, which no file could parse.
- `Admin\ObjectController::storeFromDefaultForm()`, `handleObjectDeletion()` and
  `handleObjectDeletionFromUserSide()` take an optional `$authorize` callback (ownership /
  permission of the posted id). A user-side deletion without one falls back to
  `DynamicObject::accessGranted()` for the operation and otherwise refuses.
- `Common\Paginator::$queryStr` is URL-encoded (RFC 3986) instead of entity-encoded; page hrefs
  are HTML-escaped once at emission, so `q=a%26b` survives the round trip.
- `Common\Blocksadmin`: every write path (`orderBlock()`, `updateBlock()`, `isBlockCloned()`,
  `deleteBlock()`) validates the XOOPS token itself and fails closed; the delete link carries a
  token. A dispatcher must not call `$xoopsSecurity->check()` before delegating.

### Fixed
- HTML truncation preserves short entity-encoded input and bounds the ending for short limits.
- ModuleTools 1.5.0 advertises API 1.1.0 so consumers can require its added public surface.
- API compatibility checks reject stale approvals; accepting a baseline clears approvals only after saving succeeds.
- CSV export neutralizes line-feed-prefixed cells; dependency review uses the verified v5.0.0 action commit.
- Row cloning preserves SQL NULL; enum metadata is scoped to the active database.
- HTML truncation recognizes complete entities and counts multibyte offsets correctly.
- Update checks use GitHub's latest stable release and compare tags with a leading v correctly.
- `Common\Blocksadmin::isBlockCloned()` casts the request-supplied module and group ids before
  building the INSERT statements; `updateBlock()` deletes only the block's own `block_read`
  permission rows instead of every row sharing the item id.
- `Common\Highlighter` matches on the raw text and escapes each piece afterwards, so terms
  containing `&`, quotes or `<` are found, and a term such as `amp` can no longer split an entity.
- `Common\Blocksadmin::deleteBlock()` was reachable from a plain GET link with no token (CSRF);
  it now also refuses module/system (`M`/`S`) blocks server-side and removes the block's
  `block_read` permission rows and template rows instead of leaving them orphaned.
- `Admin\ObjectTable`: a `filter_<key>` value went into `Criteria` unescaped (SQL injection on
  user-side tables); only a value the handler's option method offered is accepted, escaped.
- `Form\ObjectFormBuilder`: values were taken with `getVar('e')`, which is raw for URL, EMAIL,
  OTHER, FLOAT, ENUM and time fields, and `XoopsFormText` emits its value verbatim (stored XSS in
  edit forms). Text controls now receive the stored value escaped once; option controls receive
  the raw value so an option key containing `&`, quotes or `<` is still pre-selected.
- `Admin\ObjectController::postDataToObject()` no longer writes fields hidden from the form or
  marked read-only (mass assignment), skips an array posted for a scalar field (`strlen(array)`
  TypeError in core), and validates `redirect_page` / the referer as on-site targets.
- `Admin\ObjectTable`, `Admin\SingleView`, `Admin\Export` and `DynamicObject::getValueFor()`
  double-encoded TXTBOX values and showed TXTAREA HTML literally while leaving URL/EMAIL/OTHER
  values unescaped; one rule now applies (`Internal\Presentation\ObjectValuePresenter`).
  A column/row value method returns presentation HTML in both the table and the single view.
- `Common\Confirm` emitted hidden-field values unescaped.
- `Common\Breadcrumb::render()` used `require` on `class/template.php`, redeclaring `XoopsTpl`.
- `Common\VersionChecks` threw `Undefined constant` on the failure path: the consumer's
  `_AM_<MODULE>_ERROR_BAD_*` / `_CO_<MODULE>_ERROR_BAD_*` constant is used first, then the package
  catalog (now loaded here), then a literal.
- `Common\DirectoryChecker` / `Common\FileChecker`: with an explicit base path a `..` segment in a
  not-yet-existing tail passed the containment check; `setDirectoryPermissions()` chmod-ed files and
  `setFilePermissions()` directories; `handleRequest()` did not require an administrator; a `0777`
  argument was compared raw while the button applied `0755`, so the page kept offering the button.
- `Common\Cloner::handleAdminRequest()` requires an administrator and exits after every redirect.
- `Admin\Export::csvCell()` exempted every numeric string from the formula prefix, including `+1`;
  only a negative number keeps its sign.
- `Permission\ItemPermission::grantedItems()` / `isGranted()` with an empty or invalid group list
  reached core with no group predicate (fail open); they now return `[]` / `false`.
- `Common\TestdataSample` looked for `<language>/` inside the library folder, so non-English sample
  data never loaded; a skipped column left `INSERT INTO t (\`a\`, , \`c\`)`.
- `Common\LetterChoice::render()` overwrote the last letter with the "Other" entry (Z vanished),
  hard-coded `?init=Other`, and ignored the `$alphabet` constructor argument.
- `Internal\Confirmation\ConfirmationResolver` threw when a module defined `_DELETE_CONFIRM` but
  not `_DELETE_LABEL`.
- `Object\DynamicObject`: core's `XOBJ_DTYPE_FLOAT` was remapped to OTHER (dropping the float cast);
  `setErrors()` flattened an array of upload errors to "Array".
- `Common\Output::selectSorting()` threw a TypeError when the page kept `$start` local.
- `Internal\Tools\ConsumerBridgeGenerator`: a table closed by `) DEFAULT CHARSET=… ENGINE=…;` or
  `) AUTO_INCREMENT=1;` never closed and swallowed the next table; `INDEX`/`SPATIAL`/`CHECK` lines
  became columns; a primary key without explicit `NOT NULL` became `?int $id = null` (so `isNew()`
  disagreed with `save()`); an inline `PRIMARY KEY` was not detected; the module dirname and
  namespace are validated as identifiers before being written into generated PHP; a column named
  `this` and a table starting with a digit produced uncompilable code; the smoke script defined the
  `XOBJ_DTYPE_*` constants with the wrong values.
- `Common\UpdateChecker` cached the answer without the installed version, so the "new version"
  banner survived an update for up to an hour.
- `Module\Installer::dropModuleTables()` validates and quotes the table names; `Module\ModuleContext`
  refuses an empty dirname (it defined bare `_URL`/`_PATH`/`_ADMIN` constants);
  `Common\FilesManagement::xcopy()` no longer recreates symlinks with an unchecked target.
- `Common\Highlighter` marks the longest matching term (`abc` over `ab`).
- `composer.json` declares `ext-ctype` and `ext-tokenizer`; the gate generators write LF regardless
  of platform and the `--check` comparison ignores CRLF.
- `Common\Blocksadmin::cloneBlock()` casts the request-supplied module and group ids before
  building the INSERT statements.
- `Common\Highlighter` escapes each search term the same way as the text before matching, so
  terms containing `&`, quotes or `<` are found and marked intact.
- `Common\TestdataSample::loadData()` / `saveData()` / `clearData()` require an administrator
  session and a valid XOOPS token (`TestdataButtons::isAuthorizedRequest()`); a consumer's
  `testdata/index.php` can no longer run them unguarded.
- `Common\Paginator` HTML-escapes the generated page links; `PHP_SELF` and `urlOther` could
  break out of the `href` attribute.
- `Common\Db::enumerate()` validates the table name like its siblings and parses ENUM/SET
  values correctly (`Db::enumValues()`); it previously returned only a fragment of the first value.
- `Common\VersionChecks` returns `false` when the module cannot be resolved instead of
  dereferencing the `false` from `XoopsModule::getByDirname()`.
- `Common\VersionChecks::checkVerXoops()` / `checkVerPhp()` accept the legacy `false` from
  `XoopsModule::getByDirname()` again instead of throwing a `TypeError`.
- `Common\ObjectTree` no longer installs a placeholder class when loaded before XOOPS is
  bootstrapped; a placeholder loaded once would have shadowed the real class for the whole process.
- `Persistence\PersistableHandler::setGrantedObjectsCriteria()` always adds a key restriction: with
  no grants or no module context the criteria now match nothing instead of every row. Conditions
  already in the criteria are grouped first so an OR among them cannot bypass the restriction.
- `Admin\ObjectController::storeFromDefaultForm()` no longer persists or redirects after a
  rejected upload, and returns false when a permission update fails.
- `Common\DirectoryChecker` form action and redirect accept only local paths (`javascript:` and
  `data:` schemes were passing). The shared check is `Common\Output::localPath()`.
- `Common\Cloner::clone()` removes its partial target when copying fails, and skips symlinks.
- `Internal\Tools\ConsumerBridgeGenerator`: generated repositories allow only `ASC`/`DESC` as
  the ORDER BY direction.
- `Xmf\Module\Helper::getDirname()` does not exist; every call site now uses `dirname()`
  (Blocksadmin, Cloner, Confirm, LetterChoice, TestdataButtons, TestdataSample).
- `Object\DynamicObject::setErrors()` called a non-existent `setError()`.
- `Common\Blocksadmin`: `$newid` was undefined when `store()` failed; `render()` output was echoed twice.
- `Common\Cloner`: `sprintf()` on language constants that carry no placeholder.
- `Common\Db::cloneRecord()` passed a second argument to `fetchArray()`.
- `Admin\Export` passes `escape: ''` to `fputcsv()` (PHP 8.4 deprecation).
- `Common\VersionChecks`: by-reference assignment from a function call, dead constant fallbacks.
- Strict-type mismatches in `Confirm`, `Output` and `ObjectFormBuilder` form-element constructors.

### Added
- `Admin\Table` and `Common\Highlighter` restored from the 1.4.0 path-repository build.
- Standalone package tooling: `tests/bootstrap.php` and the package scripts resolve the local
  `vendor/autoload.php` (falling back to Core's `xoops_lib/vendor/`), `composer qa` gate
  (PHPCS, PHPStan level 6 with generated XOOPS core stubs, Rector dry-run, package checks, PHPUnit),
  CI on PHP 8.4/8.5.
- `resources/language/english/common.php` shipped (required by `PackageLanguage`).

## [0.0.1] — 2026-07-22

First internal pre-release. 
