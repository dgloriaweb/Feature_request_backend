# FeatureRequest API

Start with `GET /api/application-context` from the registered frontend origin. Use the returned `application_id` in the query string for feedback lists and submissions. Examples use fictional data. Copy only the JSON block into the request body.

## Reject feedback

Find the selected row in `GET /api/user/entries?application_id=1`. If its `entry_id` is **42**, use **42** in both URLs.

1. After the user confirms, send `POST /api/entries/42/delete-confirmation` with the JSON body `{"confirm":true}`.
2. Within 120 seconds, send `POST /api/entries/42/delete` with the same Bearer token and the returned `confirmation_token` in the `X-Delete-Confirmation` header. Leave the body empty.

The entry moves to status 6 (rejected). Its votes and discussion remain available. If confirmation expires, ask the user to confirm again.

## Response messages

Feedback changes return `type` and `message`. Use `success` for completed changes, `warning` for 4xx responses and `error` for 5xx responses. Validation failures also include field messages in `errors`.
