# Simple Chat - PHP Chat Room with Admin Panel & Dashboard

A lightweight, password-protected **PHP chat room** with a full **admin panel**, **tutor dashboard**, email & Telegram notifications, broadcast notices, ban manager, audit log and Bengali (Bangla) UI. No database needed - data is stored in JSON files, so it runs on any shared hosting (cPanel / ProFreeHost / InfinityFree).

**Developer:** Redoan Ahammed - Bangladeshi Web Developer, Blogger & Musical Artist | Founder, Siox Social
Website: https://redoanahammedweb.blogspot.com/

## 🎬 Live Demo

**Preview:** https://sioxsocial02-dot.github.io/simple-chat-php/

Open the preview link, type **any password** to log in, and explore the Chat, Admin Panel and Dashboard (connected by the top tabs and bottom links). This is a static demo with sample data only — the real PHP version runs on hosting with JSON storage, email/Telegram notifications and real passwords.

## Features
- Password-protected chat room (remember password/session)
- Admin panel: message pin/hide/archive/edit/delete, users, ban manager
- Broadcast notice (info/warning/success/urgent)
- Email notifications (SMTP / PHP mail / form services) + Telegram alerts
- Bad-words filter, maintenance mode, auto-logout, audit log
- Dashboard: message/user/visit stats, charts, search
- Bengali UI, dark theme, mobile responsive
- JSON file storage - no MySQL required

## Files
- `index.php` - chat room
- `admin.php` - admin panel & settings
- `dashboard.php` - statistics dashboard
- `mail_helper.php` - email/Telegram notification helper
- `settings.example.json` - copy to `settings.json` and set your passwords
- `stresstest.rb` - simple load test script

## Setup
1. Upload all files to your PHP hosting folder.
2. Copy `settings.example.json` to `settings.json`.
3. Set `open_pass` (chat password) and `admin_pass` (admin password).
4. Make the folder writable so JSON data files can be created.
5. Open `index.php` to chat, `admin.php` for admin, `dashboard.php` for stats.

> Never commit your real `settings.json` or data JSON files to a public repository.

## Keywords
php chat room, simple chat php, chat app php, admin panel php, bengali chat, bangla chat room, password protected chat, json chat, shared hosting chat, telegram notification php, smtp email alert php

## Credits
- Icons by [Flaticon](https://www.flaticon.com) (Uicons, loaded via CDN)
- Font: Tiro Bangla (Google Fonts, OFL)
- License: MIT - see LICENSE
