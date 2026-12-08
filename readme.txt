=== SchemaDeck Structured Data ===
Contributors: bealphadigital
Tags: schema, structured data, json-ld, schema.org, seo
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage Schema.org structured data and JSON-LD in WordPress with configurable content mappings and validation.

== Description ==

SchemaDeck is a structured-data management plugin by Be Alpha. It builds a connected Schema.org graph from site, organization, and content data, then emits JSON-LD for enabled contexts.

The plugin is designed around:

* A type registry that describes supported Schema.org entities and fields.
* Site-wide organization and website identity.
* Post-type and field mappings, including WordPress core values and post meta.
* A graph layer that connects entities with stable identifiers.
* Validation before output.
* Import and export of portable settings.
* Compatibility controls for other plugins that may produce structured data.
* Filters and actions for custom integrations.

SchemaDeck does not guarantee rich-result eligibility. Search engines choose whether and how to use structured data. Test important pages with the validation tools provided by the relevant search engine after configuring the plugin.

For architecture, extension hooks, field mappings, and integration guidance, see the files in the plugin's `docs` directory in the source distribution.

= Features =

* Connected JSON-LD `@graph` output with stable canonical entity identifiers.
* Central business profile with international address, hours, coordinates, contact points, social profiles, and multiple locations.
* Public post-type detection and per-type schema mapping.
* Universal mapping from WordPress content, metadata, taxonomies, options, business data, ACF, and Meta Box.
* Per-post type, property, custom JSON-LD, preview, validation, and disable controls in classic and block editors.
* Local validation that separates structural errors, recommendations, and Google rich-result guidance.
* Versioned configuration import/export and non-sensitive diagnostics.
* Automatic duplicate controls for common SEO and commerce schema providers.
* Non-destructive migration from Hotel Schema 1.2.0.
* Documented actions and filters for custom types, sources, validation, graphs, and integrations.

= Included schema types =

Organization, EducationalOrganization, LocalBusiness, Hotel, Resort, LodgingBusiness, BedAndBreakfast, HotelRoom, Accommodation, Restaurant, FoodEstablishment, CafeOrCoffeeShop, BarOrPub, Store, ProfessionalService, MedicalBusiness, Dentist, LegalService, RealEstateAgent, AutomotiveBusiness, SportsActivityLocation, HealthAndBeautyBusiness, DaySpa, GolfCourse, EventVenue, TouristAttraction, Product, ProductGroup, Offer, AggregateOffer, AggregateRating, Review, Service, Event, Article, BlogPosting, NewsArticle, WebSite, WebPage, BreadcrumbList, Person, Course, and JobPosting.

Schema.org validity does not imply eligibility for a Google search feature.

= Optional integrations =

SchemaDeck detects integrations without making them core dependencies:

* Advanced Custom Fields.
* Meta Box.
* WooCommerce.
* Yoast SEO.
* Rank Math.
* The Events Calendar.

Each adapter is loaded safely when available. Compatibility modes decide which plugin owns overlapping schema; SchemaDeck does not remove third-party markup through output buffering.

== Installation ==

1. Upload the `schemadeck-structured-data` folder to `/wp-content/plugins/`, or install the plugin ZIP from **Plugins > Add New > Upload Plugin**.
2. Activate **SchemaDeck Structured Data** from the **Plugins** screen. Activation does not redirect you or change other plugins.
3. Open **SchemaDeck** in the WordPress admin menu.

For multisite, activate the plugin per site unless all sites should use it. Settings and migrations are stored per site.

== Configuration ==

SchemaDeck builds one JSON-LD `@graph` from a business profile, post-type mappings, and optional per-post overrides. Nothing is emitted for a post until global output and that post type are enabled.

1. Open **SchemaDeck > Business Information**. Enter the organization name and canonical URL. Add a logo, address, and contact details when you have them.
2. Open **Schema Configuration**. Leave **Enable SchemaDeck JSON-LD output** on when you are ready. Check the schema types you want, then set a default type for each public post type and save.
3. Open **Field Mapping** only when a property should come from a specific WordPress field, post meta key, or fixed value. Core title, excerpt, and featured image are used when you do not add a mapping.
4. Edit any mapped post. The **SchemaDeck** panel can disable output, override the type, replace individual properties with a JSON object, or add extra JSON-LD. Save the post, then use **SchemaDeck JSON-LD Preview** to read the graph.
5. Open **Integrations**. For Yoast SEO, Rank Math, WooCommerce, and The Events Calendar, leave **Automatic** selected unless you want SchemaDeck to own that schema or to allow both. Automatic mode lets the other plugin keep Product and Event schema so the page does not publish a duplicate.
6. Open **Validation** and review the saved configuration. After publishing, test an important URL in the search engine's rich-results tool.

Use **Tools** to export a JSON backup, import a previously exported file, or download a diagnostics report that contains no passwords or private customer data.

== Frequently Asked Questions ==

= Does SchemaDeck replace an SEO plugin? =

No. SchemaDeck focuses on structured data. It does not replace metadata, XML sitemap, analytics, or other SEO features.

= Can I use SchemaDeck with Yoast SEO or Rank Math? =

SchemaDeck includes compatibility settings intended to control which system owns structured-data output. Check representative URLs after changing modes; enabled modules and custom code can affect the final page.

= Where does field data come from? =

Mappings can use WordPress object properties and post metadata. Integrations may add other sources through documented hooks. Missing or invalid optional values are omitted rather than emitted as empty properties.

= Does uninstalling remove content? =

Uninstall removes SchemaDeck options, migration state, validation summaries, and its scheduled validation event. Content metadata is retained to avoid destructive data loss.

= Are screenshots included? =

Yes. The tested administration and frontend screenshots are included under `docs/screenshots/` in the source and release package.

== Screenshots ==

1. Overview with output, business profile, mappings, and setup status.
2. International Business Information configuration.
3. Schema type and post-type configuration.
4. Universal nested field mappings.
5. Optional integration detection and ownership controls.
6. Local validation results and custom JSON-LD.
7. Secure import, export, diagnostics, and reset tools.
8. Post editor overrides, preview, and validation.
9. Theme-independent frontend output.

== Requirements ==

* WordPress 6.4 or newer.
* PHP 7.4 or newer.
* Pretty permalinks are optional.
* No field, SEO, commerce, or event plugin is required.

== Support ==

Review the contextual help in SchemaDeck and the documentation included in `docs/`. Product information is available at https://bealpha-digital.com/schemadeck/. For support, email hello@bealpha-digital.com or visit https://wordpress.org/support/plugin/schemadeck-structured-data/. When requesting support, use the Tools screen to export the non-sensitive diagnostics report. Never send passwords, API keys, or private customer data.

== License ==

SchemaDeck is licensed under GPL-2.0-or-later. See `LICENSE`.

== Upgrade Notice ==

= 2.2.2 =

Documentation screenshots and demo data now use Prishtina. No settings or output changes.

= 2.2.1 =

Recommended for every site. Review Integrations after upgrading so Product and Event schema stay with the plugin you want to own them. Existing settings and content are kept.

= 2.2.0 =

Back up the database before upgrading a production site. After upgrading, review compatibility modes and validate representative URLs. SchemaDeck runs versioned migrations during activation or initialization without deleting content metadata.

== Changelog ==

= 2.2.2 =

* Updated documentation screenshots and demo data.

= 2.2.1 =

* Sanitize JSON-LD and editor metadata before it is stored.
* Use the schemadeck-structured-data text domain for translations.
* Keep Product and Event output inside the selected compatibility mode.
* Show SchemaDeck notices only on its own screens and the post editor.

= 2.2.0 =

* Introduced the SchemaDeck registry, mapping, graph, validation, and settings architecture.
* Added portable settings import and export.
* Added compatibility controls for structured-data integrations.
* Added versioned migration support and non-destructive uninstall behavior.
* Added developer documentation and WordPress test-suite coverage.
