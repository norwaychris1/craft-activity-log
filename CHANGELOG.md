# Changelog

## 1.0.2 - 2026-12-25

- A save that changed about 55 fields full of emoji, with values switched on, lost its log row on MySQL and MariaDB in strict mode, because the stored values were longer than the column in bytes. The values are now cut to fit the column in bytes, at a character boundary, and a cut value ends in "…". The row is always kept.

## 1.0.1 - 2026-12-25

- Store keywords: activity log, audit log, audit trail, who changed and user activity added. No change to how the plugin works.

## 1.0.0 - 2026-12-25

- Logs who created, updated, deleted, restored and moved entries, assets, categories, users and global sets, and who signed in and out.
- Field names only by default. Values and IP address are off until you turn them on.
- Drafts, revisions and bulk resaves are not logged.
- A page under Utilities with filters, a prune setting by age and a console command.
- Search (title or field name) and a date range on the log page.
- Download CSV of the filtered log.
- Follows Craft's site access: a user who is not an admin sees no rows of a site they may not edit, in the page, the widget or the CSV.
- Dashboard widget with the latest rows.
- Two user permissions: see the log, and download it.
- A proper mask icon for the Utilities menu.
