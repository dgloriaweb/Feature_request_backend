# Account access

Send JSON with `Accept: application/json` and `Content-Type: application/json`. Sign in with `POST /api/login` or its alias `POST /api/auth`. Registration also returns a token. Use `Authorization: Bearer {token}` on protected requests. Logout expires the current token.

In Postman, set `baseUrl`, `email` and `password` locally. The collection saves a successful login or registration token as `auth_token` in the active environment. For rejection, copy the confirmation response into `confirmation_token` before sending the final POST.

The admin endpoints use the same permission check as `GET /api/user/admin-access`. Feedback rejection checks membership in the entry's own application separately.
