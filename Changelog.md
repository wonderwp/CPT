# Changelog

## Unreleased

- Fixed path traversal in the (deprecated but kept) public controller's `vue` shortcode attribute: any Contributor could have an arbitrary `.php` file on the server included and executed (CPT-001).
- Fixed an access control bug letting any Contributor preview drafts, private or password-protected posts through the public controller's `detail` action (CPT-002).
- Fixed the public controller's list pagination: page 1 loaded every published post of the type instead of one page, and a huge `pageno` crashed with a fatal error (CPT-003).
- The public controller's list now enforces a security floor on criteria coming from a project's filter service: only public post statuses and viewable post types, no pagination override (CPT-004).
- The public controller now reads the `filter` manager service under its declared name (it previously read `filters` and silently never found it); `filters` is still accepted as a fallback.
- `resolveDiscoveryPaths()` now throws a `\LogicException` naming the problem when discovery runs on a service with no manager, instead of a fatal error on `null->getConfig()`.
- Documented the public controller's views security contract: shortcode attributes and posts are untrusted, unescaped input.
- `init.php` and the test scripts under `tests/` no longer execute when requested directly over HTTP or outside the CLI (CPT-007).
- Declared `wonderwp/plugin-skeleton`, `wonderwp/repository`, `wonderwp/http-foundation`, `wonderwp/dependency-injection`, `wonderwp/form` and `wonderwp/functions` as dependencies: the package previously only installed correctly alongside the full framework (D5, CPT-008).
- Added a read-only `permissions` block to the CI workflow; its third-party actions stay referenced by major-version tag (`@v4`, `@v2`), the framework's standard trade-off between stability and getting an action's own security and bug fixes (CPT-008).
- Fixed the archive rewrite-rules patch so every plugin's custom post types benefit from it, not just the first one registered; it now also covers `has_archive === true` without a custom slug, and sanitizes slugs with special characters before building the rewrite regex (D2).
- `HasLabels` now provides `provideLabels()` on its own, so a class can use the trait without writing that method itself; the old `withLabels()` name is kept as a deprecated alias (D3).
- `CustomPostTypeRegistrationException` now keeps the original `WP_Error` (`getWpError()`); `CustomPostTypeServiceInterface` no longer documents a `@throws` that never happens (D6).
- **/!\ Breaking**: `CustomPostType::register()` (the legacy registration API) now throws a `\LogicException` instead of silently doing nothing. A site still using it previously lost the post type on upgrade with no error at all; it now fails immediately, with a message pointing to `99_Upgrading.md` (D1b).
- Removed the broken `CustomPostTypeService::makeMetasAvailableInRestApi()` override, which always threw an `ArgumentCountError`; the parent's harmless deprecated stub now applies (CPT-006, resolved by D1b).
- The deprecated public controller now states it is kept for existing CPT plugins only, and steers new development toward WordPress's native Query Loop instead of a PHP controller (D1a).

## 1.0.9

- Better meta box form overridability by splitting the `displayCptsMetaBox` into several smaller ones.
