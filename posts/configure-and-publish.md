---
title: Configure and publish
date: 2026-12-10
category: Guides
description: What to change in config.ini and how to put the generated site online.
---

Everything is configured in `config.ini`:

- `[site]`: title, address, author, e-mail, language (`en` or `fr`) and timezone.
- `[assets]`: inline or separate CSS and JavaScript, always minified.
- `[features]`: search and categories.
- `[mastodon]`: the instance and account used for comments.

## Languages

All texts of the theme live in `lang/`. Set `lang = "fr"` to get the French interface, or copy `lang/en.php` to `lang/xx.php`, translate it and set `lang = "xx"`.

## Publishing

Upload the content of `dist/` with FTP, `rsync` or anything your host offers. The provided `.htaccess` adds caching, compression and a strict Content-Security-Policy for Apache; remember to put your Mastodon instance in its `connect-src` if you use comments.

Before each upload, `./build.sh` runs `check.sh`, which makes sure no draft leaked, the expected files exist and the inline JavaScript is valid (if Node is installed).
