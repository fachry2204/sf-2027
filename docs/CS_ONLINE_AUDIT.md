# CS Online (WhatsApp via MPWA): audit and plan

Date: 2026-12-08. Status: phase 1 implemented (approved 2026-12-08); see "Implemented" at the end.

## What exists today

- `app/Services/WhatsAppService.php` already calls `POST {url}/send-message` with `api_key`, `sender`, `number`, `message`. This is the MPWA API format, so the current gateway is MPWA.
- Admin › Settings › WhatsApp already stores the MPWA URL, sender number, API key (encrypted) and SSL toggle. **No new MPWA URL/token setting is needed**; only a webhook secret is missing.
- The app only sends. `notify_whatsapp` stores outgoing notifications (phone, message, time); it has no conversation, direction or read state.
- Incoming messages are never received. MPWA does not offer a "list chats" API, so the only way to get incoming chats is the MPWA **webhook**: MPWA POSTs each incoming message to a URL we give it.
- No websocket server (Reverb/Pusher) is in use, so the chat page must refresh by polling.
- Artists have a phone in `profiles.phone`, so an incoming number can be matched to an artist and their releases.

## Reference screenshot vs. phase 1

| Reference element | Phase 1 | Note |
|---|---|---|
| Stat cards: unread, waiting reply, high priority | Yes | counted from real data |
| Conversation list, search, tabs All / Unread / Assigned, pagination | Yes | |
| Chat bubbles, date divider, time, sent ticks | Yes | ticks = sent / failed only (MPWA webhook does not report read) |
| Send text | Yes | through the existing `WhatsAppService` |
| Attachment (image/file) | Receive: show link. Send: phase 2 | MPWA `/send-media` needs a public file URL |
| Emoji picker | No | native keyboard emoji works |
| Reply templates | Yes, simple | fixed list in config, editable later |
| Contact profile: name, artist ID, email, phone | Yes | when the number matches an artist |
| Assigned to (admin dropdown) | Yes | |
| Priority (Normal / High) | Yes | |
| Tags | Phase 2 | |
| Quick actions: Open in CMS | Yes | links to the user page |
| Quick actions: Create ticket, Create note | Phase 2 | no ticket module exists |
| Recent activity | Yes, simple | received / assigned / priority changed |
| Related releases | Yes | latest 3 of the matched artist |
| Email channel (icons in the list) | No | WhatsApp only, as requested |

## Plan

**Database (new migration, additive only):**
- `cs_conversations`: phone (unique), name, user_id (nullable, matched artist), assigned_to (nullable admin), priority, unread_count, last_message_at, last_message_preview.
- `cs_messages`: conversation_id, direction (in/out), body, media_url, status (received/sent/failed), sent_by (admin, nullable), created_at.
- `cs_activities`: conversation_id, user_id, action, created_at.
- New permission `manage-cs` (category `communication`) given to Super Admin; other roles get it from Admin Roles.

**Webhook:**
- `POST /webhooks/mpwa/{secret}` without CSRF or login, throttled. The secret is compared with `hash_equals`; a wrong secret returns 404.
- Stores the message, creates/updates the conversation, matches the artist by phone (08… and 628… treated as the same number). Group messages and messages sent by our own number are ignored.
- Settings › WhatsApp gets a generated **webhook secret** and shows the full webhook URL to paste into the MPWA device settings.

**Admin page `/admin/cs-online`:**
- Three columns as in the reference; on tablet the profile panel collapses; on phone list and chat are separate screens.
- Polls every 5 seconds for new messages (only while the tab is visible).
- Sending: saved as `out`, sent through `WhatsAppService::singleSend`; a failure marks the bubble "Failed" with a retry button. Opening a chat resets its unread count.
- Sidebar: "CS Online" under Users & Communication, with an unread badge.

**Security:** all message text is escaped; only `manage-cs` users can read or send; sending is throttled; the webhook secret is encrypted like the other settings; no message content in the logs.

**Tests (isolated DB):** webhook with wrong/right secret, number matching, unread count, send success/failure, permission 403, XSS escape.

## To verify with your MPWA

- The webhook body differs between MPWA versions (commonly `message`, `from`, `bufferImage`, `participant`). I will read the fields defensively, but one real test message from your MPWA is needed to confirm.
- The server must be reachable from MPWA over HTTPS for the webhook to work. A local XAMPP cannot receive webhooks.

WAITING FOR USER APPROVAL — MODULE CS ONLINE

## Implemented (phase 1)

- Migration `2026_12_08_120000_create_cs_online_tables` (cs_conversations, cs_messages, cs_activities, permission `manage-cs` for Super Admin). Not yet run on the real database.
- `app/Services/CsInbox.php`, `app/Models/Cs/*`, `app/Http/Controllers/MpwaWebhookController.php`, `app/Http/Controllers/Admin/CsOnlineController.php`, `config/cs-online.php` (reply templates).
- Views `resources/views/admin/cs-online/*`, CSS `public/css/sf-cs.css`, sidebar item with unread count, webhook URL block in Settings › WhatsApp.
- Tests `tests/Feature/CsOnlineTest.php` (10). Backups of edited files in `docs/backups/cs-online/`.
- Deploy: `php artisan migrate`, `php artisan config:clear`, then Settings › WhatsApp › Create webhook URL and paste it into the MPWA device.
