<?php
function setting_get(string $name): ?string
{
    try {
        $st = db()->prepare('SELECT value FROM settings WHERE name = ?');
        $st->execute([$name]);
        $v = $st->fetchColumn();
        return $v === false ? null : $v;
    } catch (PDOException $e) {
        return null; // settings table not synced yet
    }
}

function setting_set(string $name, ?string $value): void
{
    if ($value === null || $value === '') {
        db()->prepare('DELETE FROM settings WHERE name = ?')->execute([$name]);
    } else {
        db()->prepare('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')->execute([$name, $value]);
    }
}

/** Site root URL without trailing slash, guessed from the current request. */
function site_url_detected(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'; // CDN/proxy in front (Hostinger hcdn)
    // Path of public/ as served, minus "/public" which the root .htaccess hides, minus "/admin" when called from there.
    $path = preg_replace('#(/public)?(/admin)?$#', '', rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/'));
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $path;
}

/** Admin-set site_url if any, else auto-detected. */
function site_url(): string
{
    return setting_get('site_url') ?? site_url_detected();
}

/** Returns normalised URL, or null if invalid. Empty string means "auto". */
function normalise_site_url(string $url): ?string
{
    $url = rtrim(trim($url), '/');
    if ($url === '') return '';
    $p = parse_url($url);
    if (!$p || !in_array($p['scheme'] ?? '', ['http', 'https'], true) || empty($p['host'])
        || isset($p['query']) || isset($p['fragment'])) return null;
    return $url;
}
