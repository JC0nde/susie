---
title: Writing a post
date: 2026-12-05
category: Guides
description: Front matter, images, drafts and comments: everything a post can do.
---

A post is a Markdown file in `posts/`. It starts with a small block of metadata:

```yaml
---
title: My post
date: 2026-12-05
category: Guides
description: One sentence for search engines.
---
```

Add a time (`date: 2026-12-05 14:30`) and it shows up next to the date. Without one, only the day is displayed.

## Images

Put your images in `images/` and reference them without any path magic:

![A colourful gradient, generated for this demo](images/demo-gradient.jpg)

At build time Susie resizes the image (never enlarging it), converts it to WebP when `cwebp` or PHP's GD can, and serves a smaller version to phones. The sizes and quality live in the `[images]` section of `config.ini`.

## Drafts

Add `draft: true` to the front matter and the post is left out of the site, the sitemap, the RSS feed, `llms.txt` and the search index. `./dev.sh` still shows it while you write.

## Comments

Publish a toot about your post on Mastodon, then add its number to the front matter as `mastodon_id: 123456789`. Replies appear under the post, loaded only when the reader scrolls down to them.
