PWA Booster v1.5.4

Progressive Web App support for Botble CMS 7.5+

PWA Booster adds installable Progressive Web App functionality to
compatible Botble CMS storefronts. It provides a web app manifest,
service worker, install experience, configurable app icons, an offline
fallback page and setup diagnostics.

Features

-   Web app manifest and service-worker endpoints.
-   Browser install prompt with configurable title, message, button
    label, button colour and visibility.
-   Configurable install prompt delay and prompt position.
-   Dismissal cooldown and installed-state handling.
-   Custom app icon upload from one square image; generates 192 × 192
    and 512 × 512 PNG icons.
-   Supports JPG, JPEG, PNG, WEBP, GIF and BMP source images, subject to
    server image-processing support.
-   Configurable offline fallback page title and message.
-   Optional caching for static assets such as CSS, JavaScript, images
    and fonts.
-   Network-first handling for page navigation; HTML navigation pages
    are not stored in the offline cache.
-   Exclusions for common administrative, customer, cart, checkout and
    payment routes.
-   Automatic handling of existing manifest tags to avoid duplicate
    theme/CMS manifest declarations.
-   Read-only setup diagnostics.
-   Botble admin settings screen.

Requirements

-   Botble CMS 7.5 or later.
-   HTTPS-enabled website. Service workers require HTTPS, except on
    localhost development environments.
-   PHP version supported by the installed Botble CMS version.
-   PHP GD extension for custom icon image processing.

Installation

1.  Back up the website files and database.

2.  Extract the ZIP from the Botble project root, preserving the
    platform/plugins/pwa-booster/ directory structure.

3.  Upload or copy the platform/plugins/pwa-booster/ directory into the
    matching location on the server. For an update, overwrite the
    existing plugin files; do not remove the plugin directory first.

4.  In the Botble admin dashboard, open Plugins and activate PWA Booster
    if it is not already active.

5.  Run the following commands from the Laravel project root:

        php artisan optimize:clear

6.  Open PWA Booster in the admin dashboard, review the settings and
    save them.

7.  Visit the diagnostics endpoint and confirm that the required
    endpoints are available.

Configuration

Open Admin → PWA Booster to configure the available options. Depending
on the installed build, settings include:

-   Enable or disable PWA functionality.
-   Install prompt title, message, button label, colour and visibility.
-   Prompt display delay, position and dismissal cooldown.
-   Offline page title and message.
-   Static asset caching.
-   Custom application icon.

For custom icons, upload one square image. The plugin generates the
required 192 × 192 and 512 × 512 PNG files. Non-square images are
rejected.

Endpoints

-   /pwa-booster-manifest.json — web app manifest.
-   /pwa-booster-sw.js — service worker.
-   /pwa-booster-offline — offline fallback page.
-   /pwa-booster-diagnostics — read-only setup diagnostics.
-   /admin/pwa-booster/settings — administrator settings route.

Security and privacy notes

-   Page-navigation HTML is not stored in the service-worker cache.
    Offline navigation uses the configured fallback page rather than
    previously cached storefront HTML.
-   Common administrative, account, cart, checkout and payment paths are
    excluded from service-worker caching.
-   Static asset caching is optional and is intended for public assets.
-   Do not configure private customer documents, personalized API
    responses or other sensitive resources as public cacheable assets.
-   Review custom routes and theme-specific endpoints before enabling
    the plugin on a production store.
-   Restrict plugin settings access to authorized Botble administrators.
-   Keep Botble CMS, PHP and server dependencies updated.

Compatibility

Designed for Botble CMS 7.5+ and intended to work with compatible Botble
storefront themes, including Shofy. Theme-specific customizations may
require separate testing.

Testing after installation

-   Confirm the manifest endpoint returns valid manifest JSON.
-   Confirm the service-worker endpoint loads successfully.
-   Confirm the diagnostics endpoint reports the expected status.
-   Test installation using the browser’s own install interface.
-   Test the offline fallback after the service worker has installed.
-   Test custom icon upload and preview.
-   Test customer account, cart, checkout and payment pages while signed
    in.
-   Test on a staging site before deploying to a live store.

Browser installation UI and native install prompts vary by browser,
operating system and installation criteria. PWA Booster cannot guarantee
that every browser will display the same install prompt.

Version history

1.5.4

-   Hardened service-worker caching to avoid storing HTML navigation
    pages.
-   Improved static asset cache response checks.
-   Added cache cleanup when the service worker activates.
-   Strengthened administrator authorization for settings.
-   Added image dimension limits to custom icon uploads.
-   Improved safe handling of configurable text in JavaScript.

1.5.3

-   Automatically handles existing manifest tags.
-   Replaces the existing manifest declaration and removes duplicate
    manifest links.
-   Adds the PWA Booster manifest link when one is not present.

1.5.2

-   Added custom app icon upload from a single square image.
-   Generates 192 × 192 and 512 × 512 PNG icons.
-   Added icon previews and improved settings UI.
-   Fixed plugin view namespace registration for the offline fallback
    route.

1.4.3

-   Added standard PNG manifest icons and a maskable icon entry to
    improve installability.

1.4.1

-   Improved install prompt fallback behavior on browsers that do not
    emit the beforeinstallprompt event.

Support

For product support, contact the plugin vendor or the marketplace seller
from whom this package was obtained. Include the Botble CMS version, PHP
version, browser, relevant diagnostics output and any related Laravel
log entries. Do not send passwords, API secrets or customer personal
data.