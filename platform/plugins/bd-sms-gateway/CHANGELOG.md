## 3.0.4 - 2026-08-17
- Fixed customer OTP middleware affecting the Botble administrator login page.
- Botble admin authentication now always keeps its native email/password flow, including custom admin URL prefixes.
- Tightened OTP auth-page detection to customer/storefront login and registration routes only.
- Customer OTP login/registration and checkout OTP behavior remain unchanged.

## 3.0.3 - 2026-08-14
- Added private license-manager telemetry for trial usage and website admin contact details. Existing SMS, OTP, ecommerce notification and license behavior is unchanged.

# Changelog

## 3.0.2
- Prevent admin/customer new-order SMS from firing for Botble incomplete checkout drafts.
- New-order notifications now require OrderPlacedEvent or a finalized order transition.
- Preserves the working v3.0.0 OTP authentication flow.


## 3.0.0
- Rebuilt OTP-only login and registration as a theme-shell-preserving auth component.
- Replaces only the actual customer auth form; website header, footer, breadcrumb and layout remain untouched.
- Added robust auth-form scoring to avoid search, tracking, checkout, contact and newsletter forms.
- Uses a minimal mobile → OTP → verify flow for both login and registration.
- Existing numbers sign in; new numbers create an account automatically.
- Keeps all non-auth mobile fields unchanged.
- Removed the full-page response override that previously removed the active theme header and footer.

## 2.2.0
- Preserve the active Botble theme header, footer, navigation and page shell on OTP login/register pages.
- Replace only the native authentication form with the phone OTP interface.
- Keep tracking, checkout, contact, profile and all unrelated forms untouched.
- Add a mutation observer fallback for themes that render authentication forms asynchronously.

## 2.1.0
- Register OTP middleware globally at the Laravel HTTP kernel so Botble theme Login/Register routes cannot bypass it.
- Keep OTP-only UI strictly limited to customer Login and Register pages.
- Add a versioned frontend marker for cache/debug verification.
- Preserve checkout, tracking, contact, profile, address and every other form unchanged.

## 2.0.5 - Guaranteed OTP auth injection

- Forces OTP-only login/register UI through Laravel web middleware.
- Injects the frontend OTP client into Login/Register HTML even when the active theme skips Botble footer hooks.
- Adds a clearly visible authentication mode control in Settings.
- Leaves checkout, tracking, profile, contact and every other form untouched.

# Changelog

## 2.0.3
- Restored passwordless OTP authentication exclusively on customer login and registration pages.
- Improved theme-independent auth form detection when forms have blank or unusual action URLs.
- Kept checkout, contact, tracking and every other phone-containing form untouched.
- Enhanced order tracking to accept either the order email or the matching Bangladesh mobile number together with the order number.
- Mobile tracking securely resolves the order email server-side and then uses Botble's native tracking result flow.

## 2.0.3

- Restricted passwordless phone authentication UI to actual customer login and registration routes only.
- Restored the native Botble order-tracking form (email/mobile plus order number).
- Prevented tracking, checkout, contact and other phone-containing forms from being hidden or replaced.
- Added a versioned frontend bootstrap to bypass stale compiled Blade views.


## 2.0.1
- Added passwordless phone registration and login for Botble Ecommerce.
- Registration and login now use the same mobile-number + inline OTP flow.
- OTP is requested and verified without page reload or modal redirects.
- New customers are created automatically with a secure generated password and internal email.
- Existing customers are logged in automatically after OTP verification.
- Legacy registration middleware is bypassed while passwordless phone authentication is enabled, preventing misleading required-phone errors.
- Added a dedicated setting to enable or disable passwordless phone authentication.


## 1.4.8 - Registration phone-field compatibility fix

- Fixed Botble themes where the visible mobile input uses `phone_number`, `contact_number`, `mobile`, or another alias while native validation expects `phone`.
- Synchronizes the entered mobile number into common Botble phone-field aliases before OTP request and final registration submission.
- Expanded server-side request phone resolution, including deeply nested address/contact payloads.
- Prevents native registration submission when the entered Bangladesh mobile number is invalid, showing a direct frontend error instead.
- Keeps OTP modal, SMS log creation, native Botble email validation, remote license commands, and existing gateways intact.

## 1.4.5
- Added a shared 100-SMS trial warning and progress bar across functional pages.
- Shows used SMS, total allowance and remaining SMS.
- Shows a clear activation warning when the trial is exhausted.
- Shows compact licensed status after activation.
- Replaced empty gateway icon boxes with serial badges 01–05.
- Replaced empty Overview statistic boxes with serial badges 01–04.
- Improved gateway card spacing, height and Configure button alignment.
- Preserved the migration fixes, full plugin, trial baseline and Ashikul License Panel integration.

## 1.4.4
- Fixed `SQLSTATE[42S01]: Table bd_sms_logs already exists` during plugin updates.
- Made all BD SMS create-table migrations idempotent.
- Existing tables are now preserved and skipped instead of recreated.
- Added guards for missing OTP tables during frontend integration migrations.
- Added a repair migration for missing OTP columns and verified-phone tables.
- Made default template seeding retry-safe.
- Preserved the full plugin, 100-SMS trial and Ashikul License Panel integration.

## 1.4.3
- Restored the complete BD SMS Gateway menu and functionality during the free trial.
- Added a 100 successfully accepted SMS trial.
- Failed gateway requests do not consume the trial.
- Added an installation-specific trial baseline so old logs do not exhaust a fresh trial.
- Automatically repairs persisted `trial_limit=0` settings to 100.
- Trial usage is calculated from accepted, sent and delivered BD SMS logs.
- SMS, OTP, ecommerce notifications, admin alerts and test SMS lock after the trial ends.
- Added trial progress and remaining-message information to the License page.
- Preserved Ashikul License Panel activation, validation, deactivation and single-domain binding.
- Fixed the previous license-only sidebar behavior.

## 1.4.2
- Fixed `Undefined array key "trial_limit"` on the activation page.
- Added backward-compatible trial status keys for old compiled Blade views.
- Made all activation-view license fields null-safe.
- Preserved Ashikul License Panel activation, validation and deactivation.
- Updated the plugin version sent to the license server.
- Added safe defaults for legacy trial settings.

## 1.4.0
- Connected activation to Ashikul License Panel.
- Added remote activate, validate, refresh and deactivate operations.
- Added single-domain server enforcement and stable installation ID.
- Added encrypted local key storage, 12-hour validation cache and 72-hour offline grace.
- Removed dependency on embedded local license-key hashes.

## 1.3.1 - 2026-07-31

- Renamed the permanent Activation navigation item to License.
- Added a dedicated license status and management page beside Settings.
- Added secure license deactivation with confirmation.
- Kept license purchase, WhatsApp support, developer website, and copyright information together.

## 1.2.2 - 2026-07-31

- Added a permanent Activation item beside Settings in the top navigation and sidebar.
- Added WhatsApp number, developer website, license status, price and copyright information to the Activation page.

## 1.2.1 - 2026-07-31

- Added a US$10 single-domain license purchase notice to the activation screen.
- Added a WhatsApp purchase button with the current domain included in the message.
- Added a direct link to ashikul.info.

## 1.2.0 - 2026-07-31
- Added mandatory activation screen after installation.
- Added 50 pre-generated activation keys stored as SHA-256 hashes.
- Added local single-installation domain binding.
- Blocked SMS sending and plugin admin pages until activation.

# 1.1.6
- Fixed validation failure when an older cached settings form does not submit `verification_remember_minutes`.
- Added a dedicated Admin SMS item to the Botble sidebar.
- Added versioned settings/admin views to bypass stale compiled Blade views after dashboard ZIP updates.
- Kept saved admin recipient values when an older form is submitted.

## 1.1.4
- Added a prominent Admin SMS recipient settings card.
- Added required validation when admin new-order SMS is enabled.
- Updated health diagnostics to link directly to the admin recipient field.

## 1.1.2 - 2026-07-29

- Added a prominent New Order SMS Notifications settings card.
- Added separate customer and admin new-order switches in the UI.
- Added admin recipient input and direct links to templates and delivery logs.

# Changelog

## 1.1.0 - 2026-07-29

- Added functional frontend OTP integration for customer registration, OTP login, mobile password reset and checkout verification.
- Added server-side OTP enforcement for registration and checkout requests.
- Added secure verification tokens, resend cooldown enforcement, recently verified phone persistence and request limits.
- Added automatic customer order-confirmation SMS and admin new-order alerts.
- Added customer SMS on every ecommerce order status change.
- Added editable status-specific order templates and per-recipient duplicate prevention.
- Added synchronous fallback when queue settings are enabled but no worker is confirmed.
- Registered the public OTP middleware early enough to affect Botble public routes.
- Added dynamic-theme form detection for AJAX-rendered authentication and checkout forms.
- Added Unicode type detection for BulkSMSBD messages.

## 1.0.4 - 2026-07-29

- Fixed settings save crash on current Botble/Laravel versions where the global `setting()` helper only accepts a string key.
- Settings are now written through the underlying `SettingStore` and saved once per request.
- Boolean values are normalized to `1`/`0` before persistence.

## 1.0.3 - 2026-07-29

- Fixed Laravel 13 route reflection crash caused by nested controller arrays in Botble-style route definitions.
- Changed admin route actions to Botble-compatible `Controller@method` strings.
- Added Botble's `core` middleware and `BaseHelper::getAdminPrefix()` for native admin routing.
- Updated API routes to the same namespace-based controller action format.

## 1.0.2 - 2026-07-29

- Lowered the minimum Botble core requirement to 7.6.8.
- Reworked dashboard menu registration to the Botble 7.x-compatible API.
- Reworked admin page titles and admin routes for Botble 7.6.8 compatibility.
- Kept the ZIP upload layout with `plugin.json` at the archive root.

## 1.0.1 - 2026-07-28

- Added the required plugin `id` manifest field for Botble's ZIP uploader.
- Repacked the distribution with `plugin.json` at the ZIP root.
- Loaded plugin permissions through Botble's native `LoadAndPublishDataTrait`.

## 1.0.0 - 2026-07-28

- Initial development build.

## 1.1.3
- Added clickable “Needs attention” system-health rows.
- Added dedicated diagnostic and solution pages for each health check.
- Added missing-table details, copyable Artisan commands and direct configuration shortcuts.

## 1.1.5
- Added a dedicated **Admin SMS** page and navigation tab.
- Added a large, clearly labelled admin mobile number field.
- Added validation and saved/missing status indicators.
- System Health now links directly to the Admin SMS page.

## 1.3.0 - 2026-07-31

- Prepared package metadata for Botble Marketplace submission.
- Standardized package ID, semantic version and author details.
- Added marketplace submission notes and suggested listing content.
- Replaced the conflicting MIT declaration with a commercial single-domain license.
- Kept `plugin.json` at the ZIP root for direct marketplace validation.

## 2.0.4 - OTP-only auth control fix
- Added an explicit dashboard setting for Customer login & registration mode.
- OTP-only mode now targets only Botble customer Login and Register forms.
- Improved theme-independent auth form detection when action URLs are blank or customized.
- Checkout, tracking, contact, profile, address and other mobile fields remain untouched.
- Added a new versioned frontend bootstrap to avoid stale compiled Blade views.
