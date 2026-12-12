# BoishakhiPay for SMM Matrix (gateway ID 61)

1. **Create the folder** `app/Services/Gateway/boishakhipay`
2. **Upload** `Payment.php` into it (path: `app/Services/Gateway/boishakhipay/Payment.php`).
3. **Import** `database.sql` in phpMyAdmin on the SMM Matrix database (creates gateway `id = 61`, code `boishakhipay`). If id 61 is already used, change it first.
4. **Logo:** upload `gateway-image/boishakhipay.png` to the same folder where your other gateway images live (the SQL points to `gateway/boishakhipay.png`), or set another logo from the gateway edit page.
5. Admin panel → Payment Gateways → **BoishakhiPay** → set **API Key** and **API URL**, enable it, adjust the BDT conversion rate / limits / charges.

| Parameter | Value |
|---|---|
| api_key | Brand API key from the BoishakhiPay dashboard (default = public sandbox key) |
| api_url | Live: `https://boishakhipay.com/api/v1`, Sandbox: `https://sandbox.boishakhipay.com/api/v1` |

Test in Sandbox first, then switch to the live URL and live key.

## Notes
* Webhook / return URL is the panel's normal `ipn` route for this gateway (sent automatically as `webhook_url` and `redirect_url`).
* BoishakhiPay only accepts `redirect_url` on the brand's registered domain: register your panel domain for Live mode.
* Every payment is re-verified with `POST /verify`. A deposit is approved only if `payment_status = COMPLETED`, the verified `metadata.trx_id` matches the deposit, and the paid amount is not lower than the payable BDT amount. Webhook POSTs without the correct `X-API-KEY` are rejected.
* BoishakhiPay may add 0.01 to 0.99 BDT to make amounts unique; that is accepted.
