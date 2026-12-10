# vippromedia Auto Post

Posts one Instagram item a day (7 PM IST) from `schedule.json` and `media/`.

- `index.php` – dashboard (set password, paste Instagram access token, test, post now, log)
- `cron.php` – run hourly by the server's cron: `php cron.php`
- `lib.php` – Instagram Graph API publishing (image, carousel, reel) and token refresh
- `data/` – settings, state and log (not in git)
