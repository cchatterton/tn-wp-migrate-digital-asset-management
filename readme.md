# WP Migrate - Digital Asset Management

Author: Techn  
Version: 0.1.1<br>
Status: MVP  

## Purpose

Manually reconcile media references on non-production WordPress environments with a canonical production Media Library through an authenticated WP Migrate connection.

## Key Features

- Runs as a canonical read-only DAM catalogue provider when WordPress reports the `production` environment type.
- Provides **Settings > Digital Asset Management** on non-production environments.
- Stores PROD WP Migrate Connection Info and an optional multisite subsite ID using WordPress options.
- Validates both WP Migrate Pull and Push before accepting the production connection.
- Confirms that the DAM plugin is active on PROD and that both sites use a compatible catalogue protocol.
- Reads and caches a normalized production image catalogue only when an administrator explicitly connects, checks, or resyncs.
- Compares post content, excerpts, string post meta, featured images, and local Media Library assets.
- Remaps only exact non-production upload URLs whose relative paths exist in the production catalogue.
- Downloads missing production-backed featured-image files into their existing local attachment records and regenerates local image metadata.
- Leaves unresolved references and local-only assets untouched and reports them for review.
- Includes a self-contained native WordPress updater backed by public GitHub releases.

## Folder Structure

- `tn-wp-migrate-digital-asset-management.php`: plugin bootstrap and constants.
- `functions/`: connection, catalogue, comparison, resync, admin, AJAX, and updater logic.
- `templates/`: WordPress admin markup.
- `scripts/`: vanilla JavaScript wizard and result rendering.
- `styles/`: scoped WordPress admin styles.
- `tests/`: focused PHP regression tests.

## Important Notes

- Install and activate this plugin on PROD and every participating non-production environment.
- WP Migrate Pro must be installed and active on both connected sites.
- PROD must permit both Push and Pull and must report the WordPress environment type `production`. The `twdam_is_production_site` filter can be used by controlled hosting configuration when necessary.
- All reconciliation is administrator-triggered. The plugin registers no cron jobs, background schedules, or automatic post-migration actions.
- Version 0.1.1 is a reconciliation foundation. It reports local-only assets but does not yet package or promote them to PROD.
- The MVP catalogue supports up to 5,000 production images, 5,000 content records, and 10,000 candidate post-meta records per manual operation. Truncation is reported.
- Resync updates deterministic URL matches and materializes missing featured images. It never deletes media or writes to PROD.
- Store and handle WP Migrate Connection Info with the same care as administrator credentials.

## Future Considerations

- Add selective local-asset promotion packages and destination installation.
- Add a Production Assets tab to the WordPress media modal.
- Add configurable adapters for builder data, Options, term meta, and attachment relationships.
- Add release dependency integration with WP Migrate - Release Management while keeping both plugins independently operable.


## Controller integration — 0.1.1

Remove independent GitHub update checks and delegate updates to Techn Update Controller. Keep Beta readiness and existing feature settings, package identity and domain restrictions. Previous standalone GitHub update instructions are superseded.
