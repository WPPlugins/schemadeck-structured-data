# SchemaDeck 2.2.0 QA report

## Release candidate

- Product: SchemaDeck 2.2.0 by Be Alpha
- Legacy source audited: Hotel Schema 1.2.0 uploaded package
- Runtime tested: WordPress 7.1.5, PHP 8.3.6, SQLite Database Integration, default bundled theme
- Minimum declared support: WordPress 6.4, PHP 7.4
- Test date: 2026-12-01

## Implemented

- General schema registry with 40+ built-in Schema.org types and registration hooks.
- Connected Organization, WebSite, business, WebPage, breadcrumb, content, author, offer, venue, and room entities.
- International business profile, multiple locations, contact points, hospitality fields, and validated coordinates.
- Public post-type mapping, per-post overrides/disable controls, nested field mapping, and safe custom JSON-LD.
- Optional ACF, Meta Box, WooCommerce, Yoast SEO, Rank Math, and The Events Calendar adapters.
- Duplicate ownership controls without output buffering.
- Local structural/recommendation/rich-result guidance, previews, import/export, diagnostics, and reset tools.
- Idempotent Hotel Schema 1.2.0 migration with legacy option backup and no old-option deletion.
- WordPress.org readme, GPL license, translation template, branding, screenshots, developer documentation, and clean packaging rules.

## Automated verification

- PHPUnit: 36 tests, 100 assertions, all passing.
- Coverage areas: registry, graph relationships, stable IDs, migration and backup, mappings, imports, validation, sanitization, adapters, and security boundaries.
- PHP syntax: all plugin and test PHP files pass `php -l`.
- JavaScript syntax: admin script passes `node --check`.
- WordPress Coding Standards: PHPCS completes with zero errors and zero warnings under `phpcs.xml.dist`.
- WordPress Plugin Check 2.2.0: clean packaged release completes with no errors.
- Plugin activation: successful on WordPress 7.1.5.

## Manual verification

- Every admin tab, settings save path, editor metabox, frontend graph, import rejection, export, diagnostics, and reset confirmation was exercised.
- The SchemaDeck rename was retested across plugin metadata, admin navigation and forms, Gutenberg controls, export/diagnostic filenames, frontend markup, developer APIs, assets, and release packaging; no prior branding or identifiers remain.
- Gutenberg save locking and visible errors were verified for malformed JSON and wrong JSON root types.
- Desktop, 782 px, and 375 px layouts were checked.
- Home, singular post/page, search, category, tag, author, date archive, no-results, draft preview, and 404 requests were checked.
- Frontend checks found one valid JSON-LD script where expected, unique IDs, no empty values, no dangling references, no visible markup, and no PHP errors.
- Nine tested screenshots are stored in `docs/screenshots/`.

## Legacy migration verification

The uploaded ZIP was audited in full. It contained one plugin copy and an identical client-host-named duplicate. The duplicate is excluded. The migration covers:

- `hotel_schema_settings`.
- Business and hospitality fields, images, hours, cuisine, reservations, parent place, amenities, and social URLs.
- `cpt_map` roles and the fallback `accommodations`/`offer` mapping.
- `_schema_description`, `_schema_book_now_url`, `_schema_event_start`, `_schema_event_end`, `_schema_offer_link_type`, `_schema_external_url`, and `_schema_pdf_url`.
- Existing room/offer/event/venue metadata sources.
- Global custom JSON-LD.

Legacy options are retained after successful migration and separately backed up in `schemadeck_legacy_backup`.

## Remaining verification limits

These are not known defects, but they were not executable in this environment:

- PHP 7.4 runtime execution; compatibility was checked statically with the PHPCS PHP 7.4 test version.
- WordPress 6.4 runtime execution; automated and manual runtime testing used WordPress 7.1.5.
- Live integration tests with ACF, Meta Box, WooCommerce, Yoast SEO, Rank Math, and The Events Calendar installed.
- Classic Editor plugin testing.
- Multisite runtime testing.
- Third-party themes and multilingual plugins.
- External Google Rich Results Test and Schema.org Validator network submissions.

SchemaDeck local validation cannot guarantee search-engine rich-result eligibility.
