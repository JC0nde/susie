# Changelog

Versions follow `MAJOR.MINOR.PATCH` and are tagged on GitHub (`v1.0.0`).
Read the **Upgrade notes** of every version between yours (see the `VERSION`
file) and the one you install. Run `./test.sh` after updating.

## 1.0.1 - 2026-12-20

### Changed
- The demo home page (`pages/index.php`) no longer contains any text of yours: its
  title and description come from `[site]` `home_title` / `home_description` in
  `config.ini` (default: `title` / `description`). A new site only has to edit
  `config.ini`.

### Upgrade notes
- None required. `pages/index.php` stays yours (`merge=ours`): if you customised it,
  keep it. To use the config-driven version instead, add `home_title` and
  `home_description` to `config.ini`, then `git checkout susie/main -- pages/index.php`.

## 1.0.0 - 2026-12-19

First version in sync with the author's production blog.

### Added
- Interface languages in `lang/` (English, French). Add one by copying `lang/en.php`.
  Terminal messages (build, check, dev) follow `lang` too.
- `./test.sh`: engine tests, a fixture site built in a temporary folder, and
  deep checks of your real `dist/` (`./test.sh site`).
- `check-links.php`: broken links, missing images and dead anchors.
- Built-in JS, CSS and HTML minifiers (`minify.php`), image pipeline (`images.php`,
  `[images]` in `config.ini`), drafts (`draft: true`), `check.sh` after every build,
  coloured terminal output, build time and page weight in the footer.
- Config keys: `timezone`, `tagline`, `about_slug` (all optional) in `[site]`,
  and the `[images]` section.

### Changed
- Default theme is orange; the demo is a blog home with three example posts and an About page.
- `build.sh` stops on the first error and keeps the previous `dist/` if anything fails.

### Upgrade notes
- From the pre-1.0 repository: copy your `config.ini` values into the new one,
  add `timezone = "..."` (default is UTC), and rename or add `pages/a-propos.md`
  if you use French (the About link is shown only when that page exists).
- If you use Mastodon comments, put your instance in the `connect-src` of the
  Content-Security-Policy in `.htaccess`.
