---
title: Server-side (Layer 0) configuration
description: nginx, OpenLiteSpeed, and Cloudflare rules that block or cache bot traffic before PHP runs.
---

The companion plugin protects at the WordPress level (drop-in, mu-plugin,
plugin). For **maximum** resource savings, you can also block/cache bot traffic
at the **web server / reverse proxy layer** — before PHP runs at all. This is
the cheapest possible layer and complements the plugin.

> **Why this matters:** The plugin's bot blocker runs at `template_redirect`,
> which still boots WordPress + TEC before blocking. A server-side rule blocks
> the request **before PHP starts**, avoiding even the WordPress boot.

---

## 1. nginx

### Block known bot user-agents on event archive URLs

Add a `map` to define the bot user-agents, then a `location` rule to block them
on the dynamic event URLs.

```nginx
# In http {} context — define the bot UA map.
map $http_user_agent $is_bot {
    default 0;
    ~*Googlebot 1;
    ~*Baiduspider 1;
    ~*Bytespider 1;
    ~*GPTBot 1;
    ~*CCBot 1;
    ~*ClaudeBot 1;
    ~*PerplexityBot 1;
    ~*Amazonbot 1;
    ~*AhrefsBot 1;
    ~*SemrushBot 1;
    ~*MJ12bot 1;
    ~*DotBot 1;
    ~*YandexBot 1;
}

# In server {} context — block bots on dynamic event URLs.
# Adjust the location to match your events slug (default: /events/).
location ~ ^/events/ {
    if ($is_bot) {
        return 403;
    }
    # ... normal proxy/fastcgi handling ...
}
```

### Cache /robots.txt (cheap static response)

```nginx
location = /robots.txt {
    # Serve a static file or cache the response.
    try_files /robots.txt =404;
    expires 1d;
    add_header Cache-Control "public";
}
```

---

## 2. OpenLiteSpeed

Use an **htaccess**-style rule in the virtual host, or a rewrite rule.

```apache
# Block known bots on /events/ URLs.
RewriteEngine On
RewriteCond %{HTTP_USER_AGENT} (Googlebot|Baiduspider|Bytespider|GPTBot|CCBot|ClaudeBot|PerplexityBot|Amazonbot|AhrefsBot|SemrushBot|MJ12bot|DotBot|YandexBot) [NC]
RewriteRule ^events/ - [F,L]
```

---

## 3. Cloudflare

### WAF custom rule (block bots on event URLs)

Create a WAF custom rule:

- **Expression:**
  ```
  (http.request.uri.path contains "/events/")
  and (any(http.user_agent[*] contains "Googlebot"
       or http.user_agent[*] contains "Baiduspider"
       or http.user_agent[*] contains "Bytespider"
       or http.user_agent[*] contains "GPTBot"
       or http.user_agent[*] contains "CCBot"
       or http.user_agent[*] contains "ClaudeBot"))
  ```
- **Action:** Block (403)

### Cache rules

- **`/robots.txt`** — cache with a long TTL (it's static).
- **Event archive URLs** — if you want to cache them, use a Cache Rule with
  "Cache Everything" + a short TTL, and respect the `X-TEC-Bot-Guard` header
  the plugin sets on cache hits.

---

## 4. Recommended layering summary

| Layer | What it does | Cost |
|---|---|---|
| **Server-side (this doc)** | Blocks bots before PHP runs | Cheapest |
| **advanced-cache.php drop-in** | Serves cached HTML before WP core | Very cheap |
| **mu-plugin** | Rate-limits before TEC loads | Cheap |
| **Plugin (template_redirect)** | Blocks bots within WP | Moderate |

For best results, combine the server-side rules (Layer 0) with the plugin's
drop-in cache (Layer 1). The server blocks known bots before PHP; the drop-in
serves cached pages for legit traffic without booting WordPress.
