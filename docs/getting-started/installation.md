---
title: Installation
description: Requirements and steps to install and activate TEC Bot Guard from a release zip.
---

## Requirements

- WordPress 6.7 or newer
- PHP 7.4 or newer
- [The Events Calendar](https://wordpress.org/plugins/the-events-calendar/) installed and active
- `WP_CACHE` defined as `true` in `wp-config.php` for the page-cache drop-in

:::note
The plugin tries to add `WP_CACHE` on activation, but `wp-config.php` is often not writable by the web server. Define it yourself if the drop-in is not serving cached pages:

```php
define( 'WP_CACHE', true );
```
:::

## Install from a release zip

1. Download `tec-bot-guard-<version>.zip` from the [GitHub releases page](https://github.com/managingwp/tec-bot-guard/releases).
2. In WordPress, go to **Plugins → Add New Plugin → Upload Plugin** and choose the zip.
3. Activate **TEC Bot Guard**.
4. Open the **TEC Bot Guard** menu item in the admin sidebar, directly below **Events**.

The zip contains a single top-level `tec-bot-guard/` folder. Release zips use that layout.

## What activation installs

On activation the plugin:

- Persists default options in the `tec_bot_guard_options` option so the mu-plugin has protected URL patterns immediately.
- Copies `advanced-cache.php` to `wp-content/advanced-cache.php`, unless another plugin already owns a drop-in.
- Copies `tec-bot-guard-mu.php` to `wp-content/mu-plugins/`.
- Writes the drop-in configuration to `wp-content/tec-bot-guard-cache/config.php`.
- Flushes any stale page cache entries.

## Verify the install

Run:

```bash
wp tec-bot-guard status
```

The output reports whether the master switch, bot blocking, caching, and rate limiting are enabled, plus whether the drop-in, mu-plugin, and `WP_CACHE` constant are present. You can also open the **General** tab of the settings page, which shows the mu-plugin status (**Active**, **Outdated**, or **Not installed**) and the detected TEC slugs.

## Upgrade and deactivation

- **Upgrade:** upload the new zip or replace the plugin files, then reactivate the plugin. Reactivation refreshes the installed drop-in and mu-plugin and flushes the cache.
- **Deactivation:** removes the plugin-owned drop-in, mu-plugin, and drop-in config, then flushes the page cache. Options and log files remain in place.

## Next steps

- [Configure the settings tabs](configuration.md)
- [Understand the protection layers](../guides/how-it-works.md)
