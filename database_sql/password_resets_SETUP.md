# Password reset setup

The local `blood_donate` database has already received `password_resets_migration.sql`. Apply the same migration once in each other environment before enabling password recovery there. It creates `password_resets`, `password_reset_rate_limits`, and `uinfo.auth_version` without replacing existing accounts.

Generate a separate 32-byte HMAC key for each environment:

```powershell
& 'C:\xaamppfinal\php\php.exe' -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

Place the resulting 64-character hex value in the private `.env` file, outside the web root:

```dotenv
BLIFE_PASSWORD_RESET_HMAC_KEY=<generated-64-character-hex-value>
```

The local private file at `C:/xaamppfinal/blife-config/.env` has already been configured. Do not commit that file or print its secret. Keep the existing `SMTP_USERNAME` and `SMTP_PASSWORD` entries. To deploy elsewhere, set the `BLIFE_CONFIG_DIR` process environment variable to the directory containing the private `.env` file. Set `BLIFE_APP_ENV=production` and serve the site through HTTPS; the reset endpoint rejects nonlocal HTTP requests.

The application sends codes through the existing Gmail SMTP account. Code delivery, verification, and password changes use the same `uinfo` accounts for Members, Clinics / Blood Banks, and Admins. A completed reset increments `auth_version` and revokes tracked member and admin sessions so existing logins cannot continue.
