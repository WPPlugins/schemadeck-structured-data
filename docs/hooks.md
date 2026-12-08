# Developer hooks

Arguments shown below are ordered as passed. Callbacks should return the documented value type and must not echo output.

## Registry

### `schemadeck_loaded` (action)

Arguments: `Plugin $plugin`. Fires after core services and integrations are registered. Retrieve a service with `$plugin->get( 'registry' )`, `$plugin->get( 'manager' )`, or another documented service key.

### `schemadeck_integrations` (filter)

Arguments: `array $class_names`. Filters integration class names considered during boot. Classes should fail closed when their dependency is unavailable.

### `schemadeck_integration_error` (action)

Arguments: `string $class_name, Throwable $error`. Fires when an integration throws during registration. Do not expose exception details to public output.

### `schemadeck_register_schema_types` (action)

Arguments: `Schema_Registry $registry`.

Register a schema object or an array definition before the registry is finalized:

```php
add_action(
	'schemadeck_register_schema_types',
	static function ( $registry ) {
		$registry->register_definition(
			array(
				'type'       => 'PodcastEpisode',
				'label'      => 'Podcast Episode',
				'properties' => array( 'duration' => 'string' ),
				'required'   => array( 'name' ),
			)
		);
	}
);
```

### `schemadeck_registered_schema_types` (filter)

Arguments: `array $types, Schema_Registry $registry`. Filters the final type-to-schema-object map.

### `schemadeck_builtin_schema_definitions` (filter)

Arguments: `array $definitions`. Filters raw built-in definitions before schema objects are created.

## Graph and output

### `schemadeck_schema_data` (filter)

Arguments: `array $node, string $type, ?WP_Post $post, array $mappings`. Filters an individual node after mapped values are applied. It also runs for global organization/business nodes, where post and mappings are empty.

### `schemadeck_entity_id` (filter)

Arguments: `string $id, string $type, string $canonical_url, ?WP_Post $post`. Filters a canonical identifier. Return an absolute URL and preserve stable IDs across requests.

### `schemadeck_graph` (filter)

Arguments: `array $graph, ?WP_Post $post, Schema_Manager $manager`. Filters the deduplicated node list.

### `schemadeck_schema_output` (filter)

Arguments: `array $document, Schema_Manager $manager`. Last opportunity to alter the complete `@context`/`@graph` document before JSON encoding.

### `schemadeck_skipped_invalid_node` (action)

Arguments: `string $type, string $missing_property, WP_Post $post`. Fires when a mapped node is omitted because a required property is empty.

## Mappings and settings

### `schemadeck_field_sources` (filter)

Arguments: `array $sources`. Filters source key-to-label choices. Adding a label alone does not resolve the source; pair it with controlled resolution in `schemadeck_field_value` or an integration adapter.

### `schemadeck_field_value` (filter)

Arguments: `mixed $value, array $mapping, ?WP_Post $post, string $property`. Filters a resolved, converted field value.

### `schemadeck_allowed_option_sources` (filter)

Arguments: `array $option_names`. Filters the allowlist for the `option` field source. Do not expose secrets or large options.

### `schemadeck_post_type_mapping` (filter)

Arguments: `array $mapping, string $post_type, ?int $post_id`. Filters an effective enabled mapping after registry checks.

### `schemadeck_sanitized_settings` (filter)

Arguments: `array $sanitized, array $raw`. Filters settings at the end of sanitization. Return a complete settings array.

### `schemadeck_import_configuration` (filter)

Arguments: `array $configuration, array $document`. Filters sanitized configuration before a validated import is persisted.

## Validation and ownership

### `schemadeck_validation_result` (filter)

Arguments: `array $result, array $decoded_input, Schema_Validator $validator`. The result has `valid`, `errors`, `warnings`, `recommendations`, and `google` keys.

### `schemadeck_should_output_schema` (filter)

Arguments: `bool $allowed, string $type, ?WP_Post $post, array $statuses`. Final compatibility decision for SchemaDeck-owned output.

### `schemadeck_external_schema_owner` (filter)

Arguments: `string|false $owner, string $type, int $post_id`. Integrations use this chain to declare ownership. Preserve an existing owner unless an explicit policy says otherwise.

### `schemadeck_yoast_owns_type` (filter)

Arguments: `bool $owns, string $type, int $post_id, string $mode`.

### `schemadeck_rank_math_owns_type` (filter)

Arguments: `bool $owns, string $type, int $post_id, string $mode`.

## Integration data

### `schemadeck_acf_field_value` (filter)

Arguments: `mixed $value, string $selector, int|string $object_id, mixed $raw, bool $format_value`.

### `schemadeck_meta_box_field_value` (filter)

Arguments: `mixed $value, string $field_id, int $object_id, mixed $raw, array $args`.

### `schemadeck_woocommerce_external_schema_owner` (filter)

Arguments: `string|false $owner, int $product_id`.

### `schemadeck_woocommerce_should_output` (filter)

Arguments: `bool $should_output, int $product_id`.

### `schemadeck_woocommerce_product_data` (filter)

Arguments: `array $data, WC_Product $product`.

### `schemadeck_events_calendar_external_schema_owner` (filter)

Arguments: `string|false $owner, int $event_id`.

### `schemadeck_events_calendar_event_data` (filter)

Arguments: `array $data, int $event_id, object $event_object`.

### `schemadeck_events_calendar_currency` (filter)

Arguments: `string $currency, int $event_id`. Filters the normalized event offer currency.

## Hook safety

Hooks run in front-end and administrative requests. Keep callbacks deterministic, avoid remote requests during rendering, do not insert untrusted HTML, and return JSON-safe data. Use the registry hook for new types, node/graph hooks for structured arrays, and the final output hook only when a whole-document change is necessary.
