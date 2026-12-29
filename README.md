# FeatureRequest backend

FeatureRequest helps users submit ideas, discuss suggestions and vote on features. This repository contains the backend for the application.

## Getting started

Contact the project maintainers for development access and setup instructions. Use fictional data in examples and bug reports.

### Password reset

Set `FRONTEND_URL` in the backend `.env` to the frontend origin and `FRONTEND_PASSWORD_RESET_PATH` to the frontend’s `VITE_PASSWORD_RESET_PAGE` path without the token. Set `MAIL_MAILER=log` for local testing. The mail log contains live reset links, so keep it private.

## Account help

See [Account access and privacy](docs/authentication.md) for guidance on sign-in issues and reporting concerns.

### TODO
- [x] Add localisation identifiers to api response messages (where necessary)
- [ ] Show notification on frontend as new event (?) locked user (no email)
- [ ] Delete user activity after 6 months


#### User admin
- [x] Track failed passwords across /login, /api/login and /api/auth.
- [x] Lock on failure five and return HTTP 429 for a correct password while locked.
- [x] Allow authorised admins to view and manually clear lockouts.
- [x] Test login lockouts and admin permissions.
- [x] Write the frontend prompt for the lockout message.
- [ ] Always offer an optional contact form after clicking assistance, regardless of the backend assessment. Otherwise, different responses could reveal whether an email address exists in your database.

#### Email

- [ ] Require a valid sender email address on contact forms.
- [ ] Send one-time sign-in codes for two-factor authentication (2FA).
- [ ] Alert owners to assistance requests from unfamiliar devices.
  - Send once per lockout. A language change alone should never trigger an alert.
- [ ] Send a single-use, expiring unlock link.
  - Use the registered address when the similarity threshold is met. Require confirmation before unlocking.
  - See `app/Http/Controllers/Api/Auth/LoginAssistanceController.php` in `__invoke()`. Line 24 checks the backend environment. Lines 89–92 keep production accounts locked. Lines 94–98 simulate unlocking only in local and testing environments.
  - Keep the production assistance response generic. HTTP 202 with `{"success":true}` acknowledges the request. Only re-enable sign-in after the backend confirms the account was unlocked.

#### Contacting admin for unlock
- [ ] Configure the self-service unlock threshold in `config/auth.php`.
  - Default to 90%. All five equally weighted fields must match the latest successful login for that application (user agent, platform, mobile status, language and IP address).
- [ ] Route other requests to administrators.
  - Require review below the threshold or without a prior successful login. Until email verification is available, review every request.

Bot protection without CAPTCHA
- [ ] Special id to recognize users that were logged in before
- [ ] Minimum 50 characters for additional messages.
- [ ] Maximum 1,000 characters.
- [ ] Hidden honeypot field that genuine users never fill in.
- [ ] CSRF protection.
- [ ] Server-side submission timing checks.
- [ ] Rate limiting per IP and account.
- [ ] Duplicate message detection.
- [ ] One pending assistance request per account.
