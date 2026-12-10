# Air-gapped deployment checklist

## Offline requirements

- Build the frontend assets before deployment and serve `public/build/manifest.json` plus `public/build/assets`.
- Do not depend on Google Fonts, jsDelivr, Tailwind CDN, or other runtime CDNs. The package layouts do not load font or Alpine/Tailwind CDNs in production builds.
- Bundle Arabic/Urdu fonts locally if the deployment must render Nastaliq or Naskh rather than system fallbacks. The stack uses `Noto Nastaliq Urdu`, `Noto Naskh Arabic`, then installed system fonts.
- Enable only local or private AI providers. The Copilot bubble is optional and must not be required for Studio or application startup.
- Use local package, Composer, and NPM caches or an approved package mirror. Rebuild assets before transfer.
- Provision storage, database, queue, and mail services without public SaaS dependencies unless explicitly approved.

## Before transfer

- Run `php artisan slice:clear`.
- Run `php artisan slice:cache`.
- Run `vendor/bin/phpunit`.
- Run `php artisan slice:drift` and require 0 errors before parity claims.
- Confirm `public/build/manifest.json` exists and all referenced assets are present.
- Confirm no required page loads a remote font or script.
- Confirm RTL and dark-mode token rendering at 1440, 768, and 390 px.

## After transfer

- Restore files and database backups, set production secrets locally, and run migrations.
- Verify login, one list, one record, Studio, and one write action on the local network.
- Verify the backup directory is writable and run a backup/restore verify-only drill.
