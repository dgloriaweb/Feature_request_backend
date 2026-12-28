# FeatureRequest backend

FeatureRequest helps users submit ideas, discuss suggestions and vote on features. This repository contains the backend for the application.

## Getting started

Contact the project maintainers for development access and setup instructions. Use fictional data in examples and bug reports.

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

#### Contacting admin for unlock
Bot protection without CAPTCHA
- [ ] Special id to recognize users that were logged in before
- [ ] Get email and only allow users to send email who have valid email
- [ ] Minimum 50 characters for additional messages.
- [ ] Maximum 1,000 characters.
- [ ] Hidden honeypot field that genuine users never fill in.
- [ ] CSRF protection.
- [ ] Server-side submission timing checks.
- [ ] Rate limiting per IP and account.
- [ ] Duplicate message detection.
- [ ] One pending assistance request per account.
