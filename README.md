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
- [ ] Delete entries older than 6 months if 5 or 6
- [ ] Delete entries older than 24 months by updated_date (irrelevant/outdated) unless status is > 3

#### User admin

- [x] Scope user events, lockout listing/unlocking, and admin-access checks to the selected application while preserving configured global administrators. These requests require `application_id`.
- [ ] Decide how to scope account enable/disable by application; these endpoints remain account-wide and do not require `application_id` for now.
- [x] Filter the admin user list by `application_id` and return only memberships for that application.
- [ ] Add `POST /api/admin/users/{userId}/promote` to promote a user for the selected application.
- [ ] Add `POST /api/admin/users/{userId}/revoke-admin` to revoke admin access for the selected application.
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

## TODO Impersonation

Implement a backend-only administrator “Login As” (user impersonation) feature using our existing Laravel Sanctum Bearer token authentication.

First inspect the existing authentication, middleware, permissions, application membership and user_events implementation.

Requirements:

- Associate impersonation with the administrator's existing Sanctum access token.
- Do not generate additional authentication tokens.
- Create an impersonations table containing id, admin_id, user_id, personal_access_token_id (unique), application_id, expires_at, created_at and updated_at.
- No foreign keys and no down() method.
- Implement centralized middleware after Sanctum authentication and before authorization checks.
- Transparently resolve the impersonated user through auth()->user(), auth()->id() and $request->user(), while preserving the original administrator identity and token ownership.
- Avoid modifying individual controllers wherever possible.

Endpoints:
POST /api/admin/users/{id}/impersonate
POST /api/impersonation/stop

Security:

- Only authorized administrators can impersonate.
- Enforce application membership and scope.
- Prevent self-impersonation, nested impersonation and impersonating administrators, disabled or locked users.
- Revalidate permissions and account restrictions on every request.
- Block sensitive account, security and token management operations during impersonation.
- Expire impersonation after 30 minutes without silently restoring administrator privileges.
- Handle logout, token revocation and impersonation cleanup correctly.
- Record impersonation start and end in user_events, preserving the actual administrator identity for auditing.

Include impersonation status in the existing authenticated user response.

Preserve existing authentication, login restrictions, password reset, 2FA and unrelated functionality. No frontend changes or additional Composer packages.

Keep the implementation simple, centralized and maintainable.

Before implementing, present your proposed architecture, affected files and any potential conflicts with the existing codebase. Wait for my approval.

Do not run migrations or modify any database.
