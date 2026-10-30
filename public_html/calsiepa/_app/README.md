# SIEPA calendars

Each student connects once at `/calsiepa/` and gets two private subscription links (flights + simulators, classes).

- **Upload:** the whole `calsiepa/` folder to IONOS, `_app/.htaccess` and `_app/config.php` included. Check that `/calsiepa/_app/config.php` answers 403.
- **Never overwrite or delete `_app/var/`** on the server: it holds every student's encrypted login and calendar. It only exists online.
- **`_app/config.php`:** school code (`oaci`), invite code (change it any time) and encryption key. Changing or losing the key means everyone has to connect again.
- **Updates:** no scheduled task. When a calendar app asks for a link, that calendar is re-read from SIEPA if it is too old (`Sync::REFRESH_SECONDS`: flights 20 minutes, classes 2 hours), with a fresh login each time. No SIEPA logins from 23:00 to 06:00 Spanish time (`Sync::isNight`); connecting on the page still works overnight.
- **Tests:** `C:\Users\polik\php84\php.exe _app\tests\run.php` (no network).
- **Times:** flights and simulators are UTC in SIEPA, classes are Spanish local time. All events are published in UTC.
