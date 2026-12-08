# Field mappings

A mapping connects a Schema.org property to a source and converts the source value to a safe output type.

```php
array(
	'source'     => 'meta',
	'key'        => '_event_start',
	'value_type' => 'datetime',
	'default'    => '',
	'required'   => true,
)
```

Mappings are grouped by post type and property:

```php
array(
	'event' => array(
		'startDate'        => array( 'source' => 'meta', 'key' => '_event_start', 'value_type' => 'datetime' ),
		'location.name'    => array( 'source' => 'meta', 'key' => '_venue_name', 'value_type' => 'string' ),
		'location.address' => array( 'source' => 'meta', 'key' => '_venue_address', 'value_type' => 'text' ),
	),
)
```

Dot-separated property paths create nested values. Each path segment must begin with a letter and contain only letters or digits.

## Sources

| Source | `key` | Result |
|---|---|---|
| `title` | unused | Post title |
| `content` | unused | Shortcodes and markup removed |
| `excerpt` | unused | Explicit excerpt or trimmed content |
| `featured_image` | unused | Full-size attachment URL |
| `permalink` | unused | Permalink |
| `author` | unused | Author display name |
| `published` | unused | Publication date in ISO 8601 form |
| `modified` | unused | Modified date in ISO 8601 form |
| `meta` | meta key | Single post-meta value |
| `taxonomy` | taxonomy name | Assigned term names |
| `option` | allowlisted option | Safe site option |
| `business` | business field | Value from SchemaDeck business settings |
| `constant` | unused | The mapping's `default` |
| `acf` | field name/key | Normalized ACF value when ACF is active |
| `meta_box` | field ID | Normalized Meta Box value when Meta Box is active |

The option allowlist contains `blogname`, `blogdescription`, `siteurl`, `home`, `admin_email`, `timezone_string`, `date_format`, and `time_format`. It can be adjusted with `schemadeck_allowed_option_sources`.

## Value types

* `string`: one sanitized line.
* `text`: markup removed, then sanitized as multiline text.
* `url` / `image`: URL sanitized; a numeric attachment ID is resolved first.
* `number`: float or `null` when invalid.
* `boolean`: `true`, `false`, or `null` when the value is not recognizable.
* `date`: `YYYY-MM-DD`.
* `datetime`: W3C/ISO 8601 datetime.
* `array`: existing arrays or comma/newline-separated strings, recursively sanitized.
* `object`: recursively sanitized arrays only.

`false` and numeric zero are valid values. `null`, an empty string, and an empty array are omitted. If a source is empty and the mapping contains `default`, the default is converted and used.

The `schemadeck_field_value` filter runs after conversion. Return only scalar values or arrays that can be safely represented in JSON.
