# Sample-data administration

ModuleTools 1.10.0 exposes these helpers in `Xoops\ModuleTools\Common`.
Modules that use them can check `Bootstrap::checkRuntime('1.6.0', '1.10.0')`.

| Helper | Use |
| --- | --- |
| `SampleDataAdmin::serve($helper)` | Dispatch standard sample-data operations from a module's XOOPS admin endpoint, normally `testdata/index.php`. Load and clear confirmations post to the current script by its file name, as a relative action, with `index.php` as the fallback. |
| `SampleDataAdmin::handleDashboardAction($helper)` | Handle the standard show/hide action for a module administrator with a valid token. It returns `false` for other operations. |
| `SampleDataAdmin::label($suffix, $fallback)`, `engineList($engines)` | Read a shared sample-data label and format table engine information for admin feedback. Escape the resulting text for its output context. |
| `SampleDataAdmin::isWebmaster()` | Check membership in the XOOPS Webmasters group for site-wide file operations. |

Use `TestdataSample` for the standard import, export and clear flows. Custom operations that add shared database tables or transform fixtures inside a replacement remain module-owned in 1.10.0. The shared-table ownership, transaction and staged export contracts are deferred to 1.11.0.

## Other admin helpers

- `AdminPagination` provides per-user page sizes, clamped offsets and controls that preserve action query parameters and list filters. Explicit filters take precedence over parameters in the action. With `xoops/smartyextensions` 2.0+ and an active XOOPS template, `links()` renders navigation with the current offset parameter and keeps any fragment at the end. It returns an empty string when the renderer is unavailable.
- `ConfiguredUploadFolders` reads a module's declared folders below the uploads root, displays their status and handles shared admin actions for the exact declared paths.
