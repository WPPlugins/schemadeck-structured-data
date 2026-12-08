# Installation and upgrades

## Requirements

* WordPress 6.4 or newer
* PHP 7.4 or newer
* HTTPS is strongly recommended for canonical entity identifiers

Tested up to WordPress 7.1. The `readme.txt` release metadata uses the same released WordPress version.

## Install

1. Copy the plugin directory to `wp-content/plugins/schemadeck`, or upload a release ZIP in WordPress.
2. Activate **SchemaDeck**.
3. Configure the organization/site identity.
4. Select enabled types and post-type mappings.
5. Add field mappings for representative content.
6. Review compatibility ownership if Yoast SEO, Rank Math, or WooCommerce produces schema.
7. Validate the front page and representative singular/archive pages before enabling broad output.

Activation verifies PHP, creates default options without overwriting existing values, runs pending migrations, and refreshes rewrite rules.

## Upgrade

1. Back up the WordPress database.
2. Deploy the new plugin files as one atomic release.
3. Activate the plugin if deployment deactivated it.
4. Visit an administrative page or otherwise let normal plugin initialization run.
5. Confirm the stored SchemaDeck version and review any migration notice.
6. Clear full-page/CDN caches.
7. Validate representative JSON-LD and check for duplicate ownership.

Migrations are versioned and should be idempotent: running an already completed migration must not change data. They operate on each site's options in multisite. Do not copy one site's settings blindly to another because canonical URLs and business identity may differ.

## Rollback

Restore both the previous plugin files and the database backup taken before the upgrade. Deactivation alone does not roll back migrated settings. Export settings before a significant mapping change to create an additional portable recovery point.

## Deactivation and uninstall

Deactivation clears SchemaDeck's scheduled validation event and refreshes rewrite rules; settings remain.

Uninstall removes SchemaDeck settings, version/migration options, validation summary transient, and scheduled validation event for each site. Private post metadata is intentionally retained to avoid deleting editorial work. Remove that metadata separately only after confirming it is no longer needed.

## Development test setup

Install development dependencies with Composer and provide the standard WordPress PHPUnit test library:

```sh
composer install
WP_TESTS_DIR=/tmp/wordpress-tests-lib composer test
composer phpcs
```

`WP_TESTS_DIR` must contain `includes/functions.php` and `includes/bootstrap.php`. Database credentials for the WordPress test library are configured in its `wp-tests-config.php`. Tests create and delete their own fixtures; never point the suite at a production database.
