---
title: Welcome to Susie
date: 2026-12-01
category: Susie
description: A first tour of Susie, a static site generator made of Bash and PHP, without any dependency.
---

Susie turns a folder of Markdown files into a fast static website. It needs `bash` and `php`, nothing else: no Node, no Composer, no database.

Run `./build.sh`, and the `dist/` folder contains the whole site, ready to be uploaded anywhere: HTML, a sitemap, an RSS feed, a search index and an `llms.txt` file.

The build writes to a temporary folder first, checks the result with `check.sh`, then swaps it in. If anything is wrong, your current `dist/` stays untouched.

This is an example post. Delete it, or edit it, and start writing.
