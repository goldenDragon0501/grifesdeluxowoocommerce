# Restoring a .wpress backup locally (without the plugin's upload limit)

The `.wpress` format is a flat archive (4377-byte header per file: name 255 B, size 14 B,
mtime 12 B, path 4096 B, followed by the file bytes). It contains `wp-content`
(plugins, themes, uploads, mu-plugins, languages), `database.sql` and `package.json`
— **not** WordPress core. Instead of uploading it through the plugin (size-capped), it was
restored manually:

1. Hash + mark the original read-only (SHA-256 `528F4955B5C7177DEB50438C34EEC3E9D668261D10ED0D2415817294EBE850AC`).
2. Extract with `devtools/wpress-extract.ps1 -Archive <file> -Dest C:\devstack\extract`.
3. Fresh WordPress core of the same version (`package.json → WordPress.Version`), copy
   `plugins/ themes/ uploads/ languages/ mu-plugins/` over `wp-content/`.
4. Replace the table-prefix placeholder `SERVMASK_PREFIX_` → `wp_` in a **copy** of
   `database.sql`, import with the `mariadb` client.
5. All-in-One empties `active_plugins`, `template`, `stylesheet` on export; set them back
   from `package.json` (`Plugins`, `Template`, `Stylesheet`).
6. Serialized-safe URL rewrite with WP-CLI, plugins/themes skipped:
   ```powershell
   .\devtools\wp.ps1 --skip-plugins --skip-themes search-replace 'https://grifesdeluxo.com' 'http://localhost:8080' --all-tables-with-prefix --precise
   .\devtools\wp.ps1 --skip-plugins --skip-themes search-replace 'http://grifesdeluxo.com'  'http://localhost:8080' --all-tables-with-prefix --precise
   .\devtools\wp.ps1 --skip-plugins --skip-themes search-replace 'https:\/\/grifesdeluxo.com' 'http:\/\/localhost:8080' --all-tables-with-prefix --precise
   ```
7. Make sure `wp-content/mu-plugins/000-local-safety.php` and the local `wp-config.php`
   are in place **before** loading WordPress with plugins.

To refresh from a newer backup: stop the site, drop/recreate the database, repeat 2–7
(keep `wp-config.php`, the safety mu-plugin, and the git-tracked theme folders — merge
any production theme changes with `git diff` before overwriting).
