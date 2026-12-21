# BD SMS Gateway for Botble CMS

A Bangladesh-focused SMS, OTP and ecommerce notification plugin for Botble CMS. It uses Botble's native admin layout and does not modify core or theme files.

## Included in v1.1.0

- BulkSMSBD, Alpha SMS (sms.bd), GreenWeb/BD Bulk SMS, MiMSMS V2 and configurable HTTPS gateway drivers
- Default gateway plus two fallback gateways
- Encrypted API credentials, delivery logs, templates and test SMS
- Bangladesh phone normalization (`01...`, `8801...`, `+8801...`)
- Secure hashed OTP with expiry, resend cooldown, attempt limit and request rate limits
- Registration OTP gate on customer registration forms
- “Login with OTP” on customer login pages
- Password reset using mobile OTP
- Checkout OTP gate with minimum order total and recently-verified-phone bypass
- Customer order confirmation SMS
- Admin new-order SMS to one or more configured mobile numbers
- Customer SMS whenever the Botble ecommerce order status changes
- Status-specific editable templates for pending, processing, completed, canceled and returned orders
- Synchronous sending fallback when no queue worker is confirmed
- Botble-native admin menu, settings, permissions and dark-mode-compatible UI

## Fresh installation

1. Upload the ZIP from **Admin → Plugins → Add new → Upload plugin**.
2. Activate **BD SMS Gateway**.
3. Run migrations and clear caches if your hosting does not do this automatically:

```bash
php artisan migrate --force
php artisan optimize:clear
php artisan cms:user:rebuild-permissions
```

4. Open **BD SMS → Gateways**, configure and enable at least one gateway.
5. Open **BD SMS → Settings**, enable the service and select the default gateway.
6. Configure the admin mobile number(s) and desired OTP/order notification switches.
7. Send a test SMS before enabling live OTP.

## Updating from 1.0.x

Overwrite the existing `platform/plugins/bd-sms-gateway` files with this build, then run:

```bash
php artisan migrate --force
php artisan optimize:clear
php artisan route:clear
php artisan view:clear
```

Do not remove the plugin from Botble unless you intend to remove its stored settings/data.

## Frontend behavior

The plugin injects a theme-scoped OTP modal and controls into Botble public pages:

- Registration: submitting the form opens OTP verification; the original registration request proceeds only after verification.
- Login: normal password login remains available and an additional **Login with OTP** button is shown.
- Forgot password: the normal email flow remains available and an additional mobile OTP reset option is shown.
- Checkout: order submission is blocked until the checkout phone is verified when the feature is enabled.

The integration is selector-based and designed for standard/custom Botble ecommerce themes without editing theme templates.

## Ecommerce notifications

Templates used by automatic notifications:

- `order_created_customer`
- `order_created_admin`
- `order_status_changed_customer`
- `order_status_pending`
- `order_status_processing`
- `order_status_completed`
- `order_status_canceled`
- `order_status_partial_returned`
- `order_status_returned`

All are editable from **BD SMS → SMS Templates**.

## Queue

Automatic order messages use the configured queue only when both of these are true:

- **Use Laravel queue for automatic SMS** is enabled.
- **A queue worker is continuously running** is checked.

Otherwise messages are sent synchronously so they do not remain stuck.

Example worker:

```bash
php artisan queue:work --queue=sms,default
```

OTP messages are always sent immediately because the customer is waiting for the code.

## Developer API

```php
use Ashikul\BdSmsGateway\DTOs\SmsMessage;
use Ashikul\BdSmsGateway\Facades\BdSms;

$result = BdSms::send(new SmsMessage(
    to: '01712345678',
    message: 'Your order has been confirmed.',
));
```

## Supported versions

- Botble CMS: 7.6.8+
- PHP: 8.1+

## License

MIT — Copyright 2026 Ashikul Islam.


## License activation
After activation from Botble Plugins, open **BD SMS Activation**, enter one supplied key, and activate it for the current domain. The plugin stores only a SHA-256 key hash and the normalized domain.


## Commercial license

BD SMS Gateway is licensed for one production domain per activation key.
Activation keys cost **US$10**.

- WhatsApp: https://wa.me/8801671410831
- Website: https://ashikul.info

See `LICENSE` for the complete license terms.

## Botble Marketplace

The ZIP is prepared with `plugin.json` at its root and package ID
`ashikul/bd-sms-gateway`. Suggested marketplace listing data is available in
`MARKETPLACE.md`.


## Ashikul License Panel
Version 1.4.0 uses the Ashikul License Panel API for activation, validation and domain release.
- Product ID: `bd-sms-gateway`
- One-domain activation is enforced by the license server.
- License status is checked every 12 hours.
- A 72-hour offline grace period is available after a successful validation.
- License keys are encrypted in Botble settings and are never displayed again.

## Free trial

A fresh installation can send up to 100 successfully accepted SMS without a
license. Failed requests do not consume the allowance. Existing historical SMS
logs are excluded through an installation baseline. After the trial is used, an
Ashikul License Panel key is required to continue sending.
