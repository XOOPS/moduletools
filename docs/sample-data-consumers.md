# Sample-data administration

ModuleTools 1.10.0 exposes these helpers in `Xoops\ModuleTools\Common`.
Modules that use them can check `Bootstrap::checkRuntime('1.6.0', '1.10.0')`.

| Helper | Use |
| --- | --- |
| `SampleDataAdmin::serve($helper)` | Dispatch standard sample-data operations from a module's XOOPS admin endpoint. |
| `SampleDataAdmin::handleDashboardAction($helper)` | Handle the standard show/hide action and return whether it was handled. |
| `SampleDataAdmin::label($suffix, $fallback)`, `engineList($engines)` | Read a shared sample-data label and format table engine information for admin feedback. Escape the resulting text for its output context. |
| `SampleDataAdmin::isWebmaster()` | Check membership in the XOOPS Webmasters group for site-wide file operations. |
| `SampleDataSelection` | Verify actions from the standard selector in a custom handler. Construct it with the module's testdata directory, dirname and current XOOPS security service. |
| `SampleDataFiles::fixtures($directory)` | Get validated-set YAML fixture paths by table name. If both extensions are present, `.yml` takes precedence over `.yaml`. |
| `SampleDataFiles::uploadPairs($root, $directory)` | Validate the set's uploads and find the source and standard destination for the module. |
| `SampleDataFiles::copyUploads($root, $directory, $destination)` | Copy a set's uploads as webmaster. Omit the destination for the standard module uploads folder or pass a module-configured directory below `XOOPS_UPLOAD_PATH`. The export index guard stays in the export. |
| `FilesystemPath::isSafe($path)`, `isWithin($path, $base)`, `isLink($path)` | Check local path syntax, lexical and resolved containment, or a symbolic link or junction. Check containment before opening a user-derived path. |

`SampleDataSelection::authorize($post)` consumes the selector token for a custom action such as export.
`confirmImport($id, $version, $post)` verifies the confirmed selector POST and returns the set directory.
For a custom import with its own confirmation flow, `importDirectory($id)` resolves the set and verifies its recorded fixtures and uploads.
Check module permissions before calling these methods. Resolve the set, check confirmation and perform the import while holding the same module lock.

Use `TestdataSample` for the standard import, export and clear flows. Custom operations that add shared database tables or transform fixtures inside a replacement remain module-owned in 1.10.0. The shared-table ownership, transaction and staged export contracts are deferred to 1.11.0.

## Other admin helpers

- `AdminPagination` provides per-user page sizes, clamped offsets and controls that preserve list filters. With `xoops/smartyextensions` 2.0+ and an active XOOPS template, `links()` renders navigation. It returns an empty string when the renderer is unavailable.
- `ConfiguredUploadFolders` reads a module's declared upload folders, displays their status and handles the shared admin actions for those paths.
