# Site Activity Log for Craft CMS

An activity log for Craft 5. See who created, updated, deleted, restored or moved entries, assets, categories, users and global sets, and who signed in or out. It keeps field names only by default, no IP address, and clears out old rows on its own.

## Install

```
composer require urgesta/craft-activity-log
php craft plugin/install urgesta-activity-log
```

Needs Craft 5.0 or later.

## What it logs

| What happened | Logged as |
|---|---|
| A new entry, asset, category, user or global set | `created` |
| A saved change | `updated`, with the names of the fields that changed |
| Moved to the trash | `deleted` |
| Deleted for good | `deleted-for-good` |
| Brought back from the trash | `restored` |
| Moved in a structure | `moved` |
| A sign-in or sign-out | `signed-in`, `signed-out` |

Each row holds the time (UTC), the kind of content, its id and site id, its title, the id of the user who did it (empty for the console or a queue job), and the changed field names.

What is not logged: drafts and revisions (only the saved result is), saves made by a bulk resave or by propagating an entry to other sites, and failed sign-ins (they would store the name someone typed).

## Privacy

- Field names only. The new value of a field is kept only if you switch on "Keep the new value of changed fields" in the settings, and then cut to 300 characters.
- No IP address unless you switch it on.
- A user is logged by id only, with no name or email.
- Nothing leaves your server: no outside call, no analytics.
- Rows older than the number of days you choose (365 by default) are deleted once a day, on the first logged action of the day.

## See the log

Control panel, Utilities, Activity Log. Newest first, 50 to a page, with filters for what happened, the kind of content, the user id and a date range, and a search box that matches a title or a changed field name.

**Download CSV** saves what the filters show (up to 100,000 rows) as a UTF-8 CSV file. Cells that start with `=`, `+`, `-` or `@` get a leading apostrophe so a spreadsheet does not run them as formulas.

**Sites:** on an install with more than one site, a user who is not an admin sees only the rows of sites they may edit (plus rows that belong to no site), on the page, in the widget and in the CSV. This is Craft's own rule for site access. Admins and one-site installs see every row.

**Dashboard widget:** Dashboard, New widget, Recent activity. It shows the latest 1 to 20 rows.

## Permissions

Admins can do everything. For other users (Craft Pro), tick these under Users, Permissions, Activity Log:

- **See the activity log** (needed for the page and the widget; the user also needs the Utilities, Activity Log permission Craft adds itself)
- **Download the activity log as CSV**

## Settings

Settings, Plugins, Activity Log, or `config/urgesta-activity-log.php`:

```php
return [
    'types' => ['entry', 'asset'],   // entry, asset, category, user, globalSet
    'logSignIns' => true,
    'logValues' => false,
    'logIp' => false,
    'pruneAfterDays' => 365,         // 0 keeps everything
];
```

## Clean up by hand

```
php craft urgesta-activity-log/prune
php craft urgesta-activity-log/prune --days=30
```

## Good to know

- The log never stops a save, delete or sign-in: if it cannot write a row, it writes a warning to Craft's own log and carries on.
- Craft keeps its own revisions of entries. This plugin does not replace them: it answers "who did what, when" across the whole site.

## Tests

```
ACTIVITYLOG_AUTOLOAD=/path/to/a/craft/project/vendor/autoload.php vendor/bin/phpunit
```
