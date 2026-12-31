<figure>
  <img src="susie.webp" width="100" alt="Logo SSG SUSIE: Susie Derkins, de la bande dessinée Calvin et Hobbes, debout en salopette avec les sourcils froncés et un regard agacé vers le haut.">
  <figcaption>Susie Derkins, tirée de <em>Calvin et Hobbes</em> © Bill Watterson / Andrews McMeel Syndication.</figcaption>
</figure>

#  Susie
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](https://opensource.org/licenses/MIT)
[![PHP Version](https://img.shields.io/badge/PHP-8.0%2B-blue.svg)](https://www.php.net/)
[![Dependencies](https://img.shields.io/badge/Dependencies-Zero-brightgreen.svg)](https://suckless.org/)

> A minimalist, high-performance static site and blog generator powered by native Bash and PHP. Built with the "suckless" philosophy in mind: no heavy dependencies, no bloated node_modules, just pure speed and efficiency.

---

## Features

- **Blazing Fast:** Compiles your entire site in milliseconds.
- **Suckless Architecture:** Only standard UNIX tools (`bash`, `grep`, `sed`, `awk`) and native PHP.
- **Zero-Downtime Atomic Swaps:** Production builds are compiled in a staging area and swapped instantly to prevent downtime.
- **Asset Pipeline:** Built-in CSS, JavaScript and HTML minifiers written in PHP (`minify.php`): no esbuild, no terser, nothing to install.
- **Image Optimization:** Images are resized (never enlarged) for desktop and mobile and converted to WebP with `cwebp` or PHP's GD, with a graceful fallback. Tuned in the `[images]` section of `config.ini`.
- **Drafts:** `draft: true` in a post's front matter keeps it out of the site, sitemap, RSS, `llms.txt` and search. `./dev.sh` shows drafts, `./build.sh` never does.
- **Safe builds:** `build.sh` stops at the first error, runs `check.sh` on a staging folder and only then swaps it into `dist/`.
- **Link checker:** `php check-links.php [dist|dist_tmp|dist_dev]` reports broken internal links, missing images and dead `#anchors` on demand.
- **Tests, separate from the build:** `./test.sh` runs the engine tests (minifiers, front matter, languages, a fixture site built in a temp folder; your content is never touched). `./test.sh site` runs deep checks on your real `dist/` (feeds, canonical URLs, links, comments/CSP coherence). Run them after changing the engine, not on every build.
- **Search:** Client-side, accent-insensitive search (Ctrl+K or `/`) with a chunked index.
- **Languages:** Interface texts live in `lang/` (English and French included).
- **Privacy-friendly comments:** Mastodon replies, loaded only when the reader scrolls to them, sanitised in the browser.
- **AI-Ready (Native `llms.txt`):** Automatically maps and generates a dynamic context discovery manifest for LLMs and AI crawlers on every build.
- **SEO & Syndication:** Built-in dynamic XML sitemaps and universal RSS feed generation.
- **Live Dev Mode:** Includes a lightweight hot-reloading mechanism for local development.

## Directory Structure

```text
.
├── dist/               # Compiled production-ready static files (gitignored)
├── components/         # Header, footer, schema.org, e-mail link
├── generators/         # Core PHP page and post compilers
├── images/             # Raw image assets (PNG, JPG) to be optimized
├── pages/              # Static layout pages (PHP or Markdown)
├── posts/              # Markdown blog posts
├── lang/               # Interface strings (en.php, fr.php, ...)
├── layouts/            # Base HTML layout (main.php)
├── templates/          # Post and category wrappers
├── check.sh            # Post-build verification (no leaked draft, files present, JS valid)
├── check-links.php     # On-demand check of links, images and anchors
├── test.sh             # Engine tests and deep site checks (tests/)
├── build.sh            # The orchestrator pipeline script
└── config.ini          # Global runtime environment configuration
```
## Getting Started
### Prerequisites

You only need standard terminal utilities and PHP installed locally:

- Bash (4.0+)
- PHP (8.0+ recommended)
- cwebp (optional): used for WebP when installed, otherwise PHP's GD is used
- Node.js 16+ (optional): only used by `check.sh` to syntax-check the generated inline JavaScript (`node --check`). Without it, that check is skipped

## Installation & Usage

1. Clone the repository:
 ```bash
git clone https://github.com/JC0nde/susie.git
cd susie
```
2. Configure your site:
Edit the config.ini file at the root: address, title, author, e-mail, language (`en` or `fr`), timezone, optional header tagline, images, Mastodon instance, features. If you use Mastodon comments, also put your instance in the `connect-src` of the Content-Security-Policy in `.htaccess`.

The repository ships with a small demo (three posts and an About page): replace the files in `posts/` and `pages/` ; the demo home page (`pages/index.php`) takes its title and description from `home_title` and `home_description` in `config.ini`, so you rarely need to edit it.

About page: the footer links to `/<about_slug>.html` (`about` for English, `a-propos` for French) when `pages/<about_slug>.md` exists, and shows no link otherwise. Name your page accordingly or set `about_slug` in `[site]`.

Icons: any `favicon*.*` and `apple-touch-icon*.*` file at the project root is copied to `dist/` and linked automatically.

Adding a language: copy `lang/en.php` to `lang/xx.php`, translate it and set `lang = "xx"`.

3. Trigger the orchestrator build:
```bash
./build.sh
```
Your fully optimized static site will be compiled into the dist/ directory, ready to be served by Apache, Nginx, or any static hosting platform. When you upload with FTP, remember that most clients do not delete remote files: remove stale pages by hand.

4. Developement Mode (with Hot-Reload)
To preview live changes while writing posts, toggle DEV_MODE=1 and serve the dist/ directory via PHP's built-in server:
```bash
./dev.sh
```

## Updating

Your content (`config.ini`, `pages/`, `posts/`, `images/`, your `.htaccess`) is yours; the rest is the engine. Never edit the engine inside your site: change it in Susie, then update.

1. Read `CHANGELOG.md` (your version is in `VERSION`), especially the *Upgrade notes*.
2. Make sure your work is committed (`git status` is clean).
3. Tell Git to keep your files when both sides changed them (once per clone):
   ```bash
   git config merge.ours.driver true     # the shipped .gitattributes does the rest
   ```
4. Update and check:
   ```bash
   git pull                              # or: git fetch susie && git merge susie/main
   ./build.sh && ./test.sh
   ```

If you deleted the demo posts or pages and Git reports "deleted by us" on them, keep them deleted with `git rm posts/welcome-to-susie.md` (and so on), then commit.

Private site repository: add this repository as a second remote (`git remote add susie https://github.com/JC0nde/susie.git`), and the first time link the histories without touching your files: `git merge susie/main --allow-unrelated-histories -s ours`. After that a plain `git merge susie/main` brings only new changes.

## License

This project is open-source and available under the MIT License.
