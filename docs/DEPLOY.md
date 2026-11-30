# Deploying AI Pledge Outreach + Service Provider Marketplace

One checklist for both modules. Details live in `docs/ai-pledge-outreach.md` and `docs/marketplace/README.md`.

## 1. Code and database

```bash
composer install --no-dev --optimize-autoloader      # adds anthropic-ai/sdk
php artisan migrate --force                          # additive only; see rollback below
php artisan db:seed --class=MarketplaceSeeder --force  # 31 regions + 19 categories (safe to re-run)
php artisan db:seed --class=InvitationTemplateSeeder --force  # starter invitation card templates (safe to re-run)
php artisan storage:link                             # portfolio media on the public disk
php artisan optimize                                 # config/route/view caches (verified to work)
```

**Back up the database before migrating.** The migrations only add tables and columns. The one data change sets pledges with amount 0 from `pledged` to `none`; `migrate:rollback` reverses it.

## 2. Processes

| Process | Command | Why |
|---|---|---|
| Scheduler | `* * * * * php artisan schedule:run` | `outreach:tick` (every minute), `marketplace:housekeeping` (hourly) |
| Queue worker | `php artisan queue:work --tries=1` | outreach contacts, inbound WhatsApp, call wrap-up, marketplace email/SMS |

## 3. Web server / PHP

- `APP_URL` must be the public **https** URL. Twilio, Meta and ClickPesa signatures are computed over it. Behind a TLS-terminating proxy, configure Laravel trusted proxies for that proxy only.
- For 100 MB marketplace videos, set `upload_max_filesize=110M` and `post_max_size=120M`; the web server body limit (for example nginx `client_max_body_size`) must also allow it.

## 4. Environment

Everything is optional except what the feature you switch on needs. Outreach credentials can instead be entered by the super admin under **Admin → AI Outreach**; saved values there win over `.env`.

| Feature | Variables |
|---|---|
| Outreach AI (per wedding, or platform default) | `ANTHROPIC_API_KEY` / `OPENAI_API_KEY` / `AZURE_OPENAI_API_KEY` / `OUTREACH_LLM_API_KEY` (self-hosted Swahili model) |
| WhatsApp Cloud | `WHATSAPP_API_TOKEN`, `WHATSAPP_APP_SECRET`, `WHATSAPP_VERIFY_TOKEN` |
| Twilio WhatsApp/SMS/voice | `TWILIO_SID`, `TWILIO_AUTH_TOKEN` |
| Self-hosted Swahili TTS | `OUTREACH_TTS_API_KEY` (URL is set per wedding) |
| ClickPesa | `CLICKPESA_CLIENT_ID`, `CLICKPESA_API_KEY`, `CLICKPESA_CHECKSUM_KEY` (enable checksums in the ClickPesa dashboard; no sandbox, so real money) |
| Marketplace AI (off by default) | `MARKETPLACE_AI_ENABLED=true`, `MARKETPLACE_AI_PROVIDER`, `MARKETPLACE_AI_MODEL`, `MARKETPLACE_AI_BASE_URL` |
| Marketplace limits | `MARKETPLACE_MAX_VIDEO_MB`, `MARKETPLACE_MAX_IMAGE_MB`, `MARKETPLACE_ENQUIRY_EXPIRY_DAYS`, `MARKETPLACE_QUOTE_VALIDITY_DAYS` |

Email uses the SMTP set in Admin → Gateways; SMS uses the existing gateway (Beem / Twilio / Africa's Talking).

## 5. Webhooks to register with providers

| Provider | URL |
|---|---|
| Meta WhatsApp Cloud | `https://<APP_URL>/webhooks/whatsapp` (GET verify + POST), subscribe to `messages` |
| Twilio messaging number | `https://<APP_URL>/webhooks/twilio/messaging` |
| ClickPesa | `https://<APP_URL>/webhooks/clickpesa` |

Twilio voice webhooks are generated per call.

## 6. After deploy: smoke test

1. Visit `/service-providers` while signed out: the page loads and lists no providers.
2. Admin → Marketplace admin: the queue loads. Admin → Marketplace admin → Categories shows 19 categories.
3. Register a test business. Admin verifies it. Search finds it.
4. On one wedding, Settings → AI Outreach: save the config and check the preview renders in Kiswahili.
5. `php artisan schedule:list` shows `outreach:tick` and `marketplace:housekeeping`.

## Invitation cards and door scanning

- Wedding → **Invitation Cards**: pick a template, edit it, print or save as PDF (exact card size, optional bleed and crop marks), and send each guest their personal link via WhatsApp click-to-chat (free, nothing to configure).
- Each card carries the guest's entrance QR. Ushers open **Scan guests at the door** on a phone; it checks a guest in once and flags repeat scans. The camera needs HTTPS.
- Uploaded card images go to the `public` disk (`storage:link` required).
- **Templates**: 30 starter designs (luxury, minimal, modern, floral, African, Islamic, Christian; portrait, landscape, square, DL ticket, postcard). Super admin adds more with “Add to library”.
- **Editor**: front and optional back side (printed two-sided), rotation, layers, undo/redo.
- **Import wording / scan** (from the editor): DOCX, TXT, CSV, XLSX are read on the server; PDF (pdf.js) and photos/scanned PDFs (Tesseract OCR: English, Kiswahili, Arabic) are read in the browser, so no server OCR setup. Files are not stored. Text is reviewed and mapped before anything changes.
- **Guests → Import Excel / CSV**: preview with duplicate and validation checks; only new guests are added.
- **Bulk sending**: Messages with `{invitation_link}` sends each guest their card by SMS/email and ticks them as sent. Print page: “Download all (ZIP of PNGs)”.
- **Card images by WhatsApp (Meta)**: Invitation cards → “Send card images by WhatsApp”. The browser draws each guest's card, the server stores the PNG (`public` disk, `weddings/{id}/invitations/cards`), and the queue worker uploads it to Meta and sends an approved template (image header). Needs, in Admin → AI Outreach: `messaging.provider = whatsapp_cloud`, `phone_number_id`, the WhatsApp token, and `messaging.invitation_template` (+ `invitation_template_language`). Create the template in Meta Business Manager: category Utility or Marketing, header **Image**, body with 4 variables, e.g. “Habari {{1}}, umealikwa kwenye harusi ya {{2}} tarehe {{3}}. Kadi yako: {{4}}. Onyesha QR mlangoni.” Statuses (sent/delivered/read/failed) arrive on the existing `/webhooks/whatsapp` subscription; failed sends retry 3 times and can be retried from the page. A guest is never sent the card twice unless “Send again” is ticked.
- **Scans**: photos can be perspective-corrected (drag 4 corners), straightened, cropped and contrast-adjusted before OCR. The reviewed text of each import/scan is kept (text only) and can be reused from “Earlier imports and scans”.
- Browser libraries (free, from CDN): qrcodejs, html-to-image, html5-qrcode, JSZip, pdf.js, Tesseract.js.

## Not included

- Marketplace payments, subscriptions and commission.
- 360dialog.
- WhatsApp interactive buttons on Twilio (they are sent as numbered text).
