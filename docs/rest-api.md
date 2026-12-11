# REST API

Namespace: `/wp-json/dastyar/v1/`

## Public (used by the widget)

These routes are public on purpose. They are rate limited per IP and never return private data.

| Method | Route | Body / params | Notes |
|---|---|---|---|
| POST | `/ask` | `message`, `history[]` | 30 requests per 5 minutes per IP |
| POST | `/chats` | `name`, `phone`, `page`, `transcript[]`, `website` (honeypot), `elapsed` | Returns `{ id, token, lastId }`. 4 per hour per IP |
| GET | `/chats/{id}/messages?after=ID` | header `X-Dastyar-Token` | Agent and system messages only |
| POST | `/chats/{id}/messages` | `text`, header `X-Dastyar-Token` | 20 per minute |

The token is returned once and stored only as an HMAC hash. A wrong token returns `403`.

## Admin (cookie auth + `X-WP-Nonce`)

| Method | Route | Capability |
|---|---|---|
| GET | `/admin/chats` | `dastyar_capability` (default `edit_others_posts`) |
| GET / DELETE | `/admin/chats/{id}` | same |
| POST | `/admin/chats/{id}/reply` | same |
| POST | `/admin/chats/{id}/close` | same |
| GET / POST | `/admin/index` (`offset`) | `manage_options` |
| POST | `/admin/test` (`message`) | `manage_options` |
