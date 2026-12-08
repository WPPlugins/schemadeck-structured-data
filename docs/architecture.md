# Architecture

SchemaDeck 2.2.0 targets PHP 7.4+ and WordPress 6.4+. The plugin uses namespaced, autoloaded classes under `BeAlpha\SchemaDeck`; class names map to lowercase `class-*.php` files beneath `includes/`.

## Request flow

1. `schemadeck.php` defines version and path constants, registers the loader, and boots the plugin on `init` at priority `0`.
2. `Settings` reads and sanitizes the single `schemadeck_settings` option. Saved values are merged over defaults; numeric arrays replace rather than recursively merge.
3. `Schema_Registry` creates built-in `Configurable_Schema` definitions and allows integrations to register more.
4. `Post_Type_Mapper` chooses a registered type for the current post type and applies per-post enable/type overrides.
5. `Field_Mapper` resolves configured WordPress, metadata, taxonomy, business, constant, ACF, and Meta Box sources into typed values.
6. A schema object builds a node. `Entity_Manager` supplies canonical `@id` values and references.
7. The graph builder rejects mapped nodes missing required properties, adds global and contextual nodes, connects them by `@id`, removes empty values, and deduplicates nodes.
8. The validator can inspect JSON or a decoded graph for shape, types, duplicate IDs, and required/recommended properties.
9. The renderer serializes a `https://schema.org` JSON-LD document only when output and compatibility policy permit it.

The registry describes supported types; it is not an executable class-name registry. Type values are restricted to Schema.org-style alphanumeric tokens.

## Principal components

| Component | Responsibility |
|---|---|
| `Settings` | Defaults, option access, deep merge, and sanitization |
| `Schema_Registry` | Built-in and third-party type definitions |
| `Abstract_Schema` / `Configurable_Schema` | Type metadata and node construction |
| `Post_Type_Mapper` | Site and per-post type selection |
| `Field_Mapper` | Source resolution, type conversion, nested properties |
| `Entity_Manager` | Stable identifiers, references, deduplication |
| Graph builder | Connected global and request-specific graph assembly |
| Validator | Structural, required, and recommended-property checks |
| Import/export service | Portable, versioned settings transfer |
| `Compatibility_Manager` | Ownership decisions when another generator is active |
| Integrations | Detection and normalized data access for ACF, Meta Box, WooCommerce, Yoast SEO, and Rank Math |

## Data model

The main option is `schemadeck_settings`. It contains:

* `version`
* `global_output`
* `business`
* `enabled_types`
* `post_types`
* `field_mappings`
* `compatibility`
* `integrations`
* `custom_json`

Post-level controls use private metadata:

* `_schemadeck_disable` disables the mapped schema for a post.
* `_schemadeck_type` selects a registered type for a post.
* `_schemadeck_overrides` supplies per-post field mapping overrides.

Entity identifiers are canonical URLs plus stable fragments such as `#organization`, `#website`, `#webpage`, and `#article`. Relationships should use `{"@id":"…"}` references instead of embedding duplicate entities.

## Security boundaries

* Administrative writes require a WordPress capability and nonce at the controller boundary.
* Settings, imports, mapping sources, property paths, and type tokens are allowlisted or sanitized before persistence.
* Option mappings use an allowlist and cannot read arbitrary options.
* Integration objects are normalized into scalar/array data; arbitrary objects are not serialized.
* JSON output is produced with WordPress JSON functions, not string concatenation.
* Imported data is treated as untrusted configuration and passes through the same sanitizer as form input.
* Deactivation preserves data. Uninstall removes plugin options and scheduled work but intentionally retains content metadata.

## Compatibility ownership

`auto`, `schemadeck`, `external`, and `both` modes express ownership. In `auto`, an active SEO plugin generally owns its common site/page/article graph, and WooCommerce owns product schema on products. `schemadeck` gives SchemaDeck ownership, `external` suppresses SchemaDeck output, and `both` permits both systems. Validate the final page whenever ownership changes.
