# Configuration

You can customise Patrol’s settings using a PHP configuration file. This is optional: each setting has a default, so you only need to include the values you want to change.

To override a setting, create `patrol.php` in your Craft project’s `/config` directory and return an array of setting names and values. For example, the following will use `/maintenance` as the maintenance page:

```php
<?php

return [
    'maintenanceModePageUrl' => '/maintenance',
];
```

All other settings keep their defaults. Add any further settings you want to change to the same array. The options below explain the available settings and their defaults. You can also manage many of these settings in the control panel under **Settings → Patrol**.

## Configuration Options

::: reference
### `primaryDomain`

**Type:** `string` · **Default:** `''`

Primary domain to enforce.
:::


::: reference
### `redirectStatusCode`

**Type:** `int` · **Default:** `302`

Redirect status code to use when redirecting.
:::


::: reference
### `sslRoutingBaseUrl`

**Type:** `string` · **Default:** `''`

Tells Patrol what base URL to use when redirecting to SSL.
:::


::: reference
### `sslRoutingEnabled`

**Type:** `bool` · **Default:** `false`

Tells Patrol to force requests to be made over `https://`.
:::


::: reference
### `sslRoutingRestrictedUrls`

**Type:** `array` · **Default:** `['/']`

Tells Patrol **where** `https://` should be enforced.

When you turn on `sslRoutingEnabled` in `config/patrol.php`, set this there too. For example, `['/']` enforces `https://` for the whole site. Without it, Patrol has no URLs to redirect unless you've saved some in the control panel.
:::


::: reference
### `maintenanceModeEnabled`

**Type:** `bool` · **Default:** `false`

Tells Patrol that your site is on maintenance mode and it should start routing traffic differently. Authorized users will see your site while unauthorized users will see either your offline page or an HTTP response with a custom status code. Control panel requests and the `maintenanceModePageUrl` page itself are always allowed through. Every other front-end request from an unauthorised visitor is redirected, including action requests such as a front-end login form.
:::


::: reference
### `maintenanceModeAuthorizedIps`

**Type:** `array` · **Default:** `['::1', '127.0.0.1']`

Exact IP addresses that should be allowed (without being logged in) during maintenance. Wildcards and partial-address prefixes are not supported.

If you use `config/patrol.php` and haven't saved Patrol's settings in the control panel, add this to the file too. Without it, the list is empty and the default addresses aren't allowed through.

Patrol uses the direct peer address unless the request came from a concrete proxy IP address or CIDR configured in Craft’s `trustedHosts` setting and the forwarded header is permitted by that proxy entry and Craft’s `ipHeaders` setting. Craft’s default `trustedHosts` value of `any` is not treated as a trusted proxy boundary for maintenance access. Configure the real proxy ranges rather than trusting forwarding headers from every caller.
:::


::: reference
### `maintenanceModeResponseStatusCode`

**Type:** `int` · **Default:** `403`

The HTTP status code to respond with when `maintenanceModePageUrl` is an empty string. Because `maintenanceModePageUrl` defaults to `/offline`, set it to `''` to use this status code instead of redirecting visitors to a page.
:::


::: reference
### `maintenanceModeAccessTokens`

**Type:** `array` · **Default:** `[]`

Access tokens that let a visitor authorize their own IP address during maintenance. See [Access Tokens](#access-tokens) for how the link works.
:::


### Access Tokens
Access tokens allow you to give someone access from their current IP address. Generate a unique token from your Craft project directory:

```shell
php craft patrol/access-token/generate
```

Store the generated value in an environment variable, then add it to your project’s `config/patrol.php` file:

```php
<?php

use craft\helpers\App;

return [
    'maintenanceModeAccessTokens' => [
        App::env('PATROL_MAINTENANCE_TOKEN'),
    ],
];
```

Send the person a link on the site's canonical HTTPS domain containing the token as the `access` query parameter. When they visit the link, Patrol authorizes their IP address and redirects them to the same URL without the token. Links opened over HTTP or on another domain are redirected without granting access.

Patrol stores IP addresses authorized this way in the database, separately from `maintenanceModeAuthorizedIps`. Access tokens therefore work on environments where `allowAdminChanges` is `false`, and the addresses they add are checked alongside the list in `config/patrol.php` without changing it. They don't appear in the **Authorized IPs** setting. Use the [`patrol/authorized-ips`](../developers/console-commands.md#authorized-ips) console commands to list or remove them.

Treat each token as a reusable password: generate a different token for each site, send it only over a secure channel, and replace it if it has been shared more widely than intended. Removing or replacing a token prevents future use of the link but does not remove IP addresses that were already authorized, so remove those with `patrol/authorized-ips/remove` or `patrol/authorized-ips/clear`.

::: reference
### `maintenanceModePageUrl`

**Type:** `string` · **Default:** `'/offline'`

The URL of the page shown during maintenance. Set this to the maintenance page you have created for your site.

For a page on the same site, use a root-relative path with a leading slash, such as `/maintenance`. A full URL to the same site causes a redirect loop, so only use one for a page hosted somewhere else.
:::
