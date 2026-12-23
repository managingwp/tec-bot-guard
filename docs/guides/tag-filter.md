---
title: Front-end tag filter
description: Replace TEC's per-tag canonical URL building with a single-query filter shortcode.
---

## Why

The Events Calendar builds one canonical URL per tag on its front-end tag filter. Each tag calls `tribe_events_get_url()`, which runs an uncached `get_term_by()` lookup of about two database queries. Sites with many tags pay that cost on every page load.

TEC Bot Guard's **Performance** tab adds a tag filter that replaces that work with a single query.

## Modes

Choose a mode on the **Performance** tab:

| Mode | Behavior |
|------|----------|
| `off` (default) | No change; TEC builds tag URLs as before |
| `form` | Renders a dropdown form with all tags using one action URL query and one `get_terms()` query |
| `autocomplete` | Renders an AJAX typeahead that searches tags as the visitor types (up to 20 results per request) |

In any non-`off` mode, the plugin also short-circuits `tribe_rewrite_pre_canonical_url` so existing per-tag links built by the theme or TEC skip the per-tag `get_term_by()` lookups.

## Render the filter

Place the shortcode where you want the filter to appear:

```text
[tec_bot_guard_tag_filter]
```

The shortcode outputs nothing when the mode is `off`.

## Potential issues warning

The **General** tab warns when the site has more than 100 tags and the tag filter mode is `off`. The warning includes the estimated query cost for the current tag count (about two queries per tag). When the filter is active, the tab confirms it.

## Settings

- `tag_filter_mode` — `off`, `form`, or `autocomplete`

See the [settings reference](../reference/settings.md) and [actions and filters](../reference/actions-and-filters.md).
