# BC: Birth Declaration Form

PHP + MySQL form for the जन्म नोंदणी child-name declaration, with an admin panel and an MCP server so an AI client can fill forms.

## Layout
```
config/config.php   DB credentials
migrations/         NNN_name.sql, applied in order (the DB schema lives here)
src/                app code (db, validation, MCP, auth, migration runner)
public/             web root: form, list, mcp.php, admin/
tests/              php -d zend.assertions=1 -d assert.exception=1 tests/<file>.php
```

## Fresh install
1. Create an empty MySQL database and put its credentials in `config/config.php`.
2. Open `/admin/` and click **Install**. (Or import `migrations/*.sql` in order in phpMyAdmin.)
3. Log in as the seeded admin, then change the password.

## Shipping changes (the sync flow)
1. Code change needs a DB change? Add a **new** file `migrations/003_what_changed.sql`. Never edit an already-deployed file.
2. Upload the code.
3. Admin → **Sync database**. It runs only the files not yet recorded in `app_migrations`, stops at the first error, and clears OPcache.

Hosting with a document root: point it at `public/`. Otherwise the root `.htaccess` routes everything there and hides the other folders.
