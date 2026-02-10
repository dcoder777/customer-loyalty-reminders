# Customer Loyalty & Reminder System

A lightweight PHP + MySQL app for:
- customer records
- loyalty points tracking (automatic/manual)
- refill/repeat visit reminders
- simple dashboard for frequent customers and upcoming reminders

## Quick Start

1. Create DB tables:
```bash
mysql -u root -p < schema.sql
```

2. Configure database credentials (optional env vars):
- `DB_HOST`
- `DB_PORT`
- `DB_NAME`
- `DB_USER`
- `DB_PASS`

3. Run app:
```bash
php -S 0.0.0.0:8000
```

Open `http://localhost:8000`.

## Notes

- Notification sending is intentionally modular and mockable through `NotificationManager` and channel classes in `lib/NotificationManager.php`.
- “Send Due Reminders” dispatches pending reminders due on or before today to mock email/sms channels and logs payloads in `notification_logs`.
