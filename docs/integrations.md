# Integrations

SchemaDeck detects integrations at runtime and does not require them. Missing integrations return no value rather than failing graph generation.

## ACF

The ACF adapter accepts a field name or key and normalizes common values:

* Scalars remain scalars after sanitization.
* URLs remain sanitized URLs.
* `WP_Post`, `WP_Term`, and `WP_User` values become small ID/name/URL arrays.
* Arrays are recursively normalized.
* Arbitrary objects become `null`.

Use the `acf` mapping source and put the field name/key in `key`. The `schemadeck_acf_field_value` filter receives the normalized value, selector, object ID, raw ACF value, and format flag.

## Meta Box

Use the `meta_box` source and put the field ID in `key`. The adapter calls the public Meta Box value API when available and applies the same object-safety rules as ACF. `schemadeck_meta_box_field_value` receives the normalized value, field ID, object ID, raw value, and field arguments.

## WooCommerce

WooCommerce product data can contribute product identity, offers, availability, brand/category, images, and related commerce values when WooCommerce is active. In `auto` compatibility mode, WooCommerce owns product schema on `product` posts to avoid duplicate `Product` nodes. Review variable products and tax display in the final rendered graph.

## Yoast SEO

Yoast commonly owns `Organization`/`Person`, `WebSite`, `WebPage`, breadcrumbs, and article nodes. In `auto`, SchemaDeck yields these common types when Yoast is active. The integration uses public status/presentation surfaces and ownership filters; it does not parse rendered HTML.

Selecting `schemadeck` ownership can suppress overlapping Yoast graph pieces through Yoast's documented graph-pieces filter. Test this mode after Yoast updates because its graph-piece classes are external API.

## Rank Math

Rank Math commonly owns site, page, article, product, event, local-business, FAQ, recipe, how-to, and video schema. In `auto`, SchemaDeck yields overlapping types. The adapter may read `rank_math_schema_*` post configuration and recursively sanitize it; it does not capture or rewrite rendered output.

## The Events Calendar

When The Events Calendar is active, SchemaDeck can map event titles, descriptions, start and end dates, event status, attendance mode, venue or virtual location, organizer, images, and ticket offers. The adapter uses the plugin's public event, venue, organizer, and cost APIs where available, normalizes values into JSON-safe schema data, and remains inactive when the dependency is missing.

Use the integration ownership controls to avoid duplicate `Event` output. The `schemadeck_events_calendar_event_data` filter can adjust normalized event data, while `schemadeck_events_calendar_currency` supplies a sanitized currency when the source plugin does not expose one.

## Custom integrations

Prefer the registry and field-value hooks over modifying output strings. Register a schema definition during `schemadeck_register_schema_types`, add a controlled field source with `schemadeck_field_sources`, then resolve it with `schemadeck_field_value` or a dedicated adapter. Always:

* Check the dependency exists before calling it.
* Normalize objects to JSON-safe arrays.
* Sanitize URLs and text.
* Return `null` for unavailable values.
* Avoid network requests during front-end rendering.
* Assign graph ownership explicitly when another plugin emits the same type.
