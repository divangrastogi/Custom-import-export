# HANDOFF & DEVELOPER GUIDE — CPT Export & Import (CEI)

Security Status: APPROVED | QA Status: APPROVED | Version: 2.0.0

Welcome to the CPT Export & Import (CEI) Handoff and Integration Guide. This document provides developers and system administrators with the technical details necessary to maintain the system, manage scheduled cron events, inspect database options, and extend the plugin with custom providers and transformers.

---

## 1. System Maintenance Guidelines

### Stuck Queue Diagnosis & Repair
If a background job becomes stuck in a `queued` or `running` state (commonly caused by cron failures, hosting timeouts, or database locks), take the following steps:
1. **Locate the Stuck Option**: Identify the stuck job option in `wp_options`. CEI jobs are prefixed with `cei_job_` followed by their UUID (e.g. `cei_job_8e36780c-ea1f-4efc-8062-817ab3de520b`).
2. **Clear the Job**: You can safely delete this option. Doing so cancels the background task. In WP-CLI:
   ```bash
   wp option delete cei_job_8e36780c-ea1f-4efc-8062-817ab3de520b
   ```
3. **Clean Up Temporary Chunks**: If an import job was chunked, remove any remaining chunk files located in `/wp-content/uploads/cei-imports/chunks/` to keep the filesystem clean.

### Audit Log Maintenance
CEI maintains a serialized option `cei_event_log` in the `wp_options` table containing a history of import/export operations.
- **Auto-Pruning**: The logger automatically prunes the audit trail to a maximum of **100 entries** (`CEI_Logger::MAX_ENTRIES`) on every write.
- **Daily Cron Pruning**: A scheduled daily cron event (`cei_prune_logs`) executes `CEI_Logger::prune()` to ensure the option size remains minimal.
- **Manual Clear**: If you want to wipe the event logs immediately:
   ```bash
   wp option delete cei_event_log
   ```

### Storage Purging & Database Log Cleaning Features
CEI provides native administrative maintenance actions directly inside the Bento Dashboard to purge orphaned files and flush log databases instantly:

1. **Orphaned Export Storage Purging (`wp_ajax_cei_purge_exports`)**:
   - **Dashboard Control**: Click the **Purge Storage** button inside the Logs & Maintenance tab.
   - **Operation**: Safely scans `/wp-content/uploads/cei-exports/` and deletes all legacy or temporary `.json` export packages using `wp_delete_file()`.
   - **Security**: Validates the `cei_purge_exports` action nonce and restricts execution to users holding `manage_options` capability.
   - **System Fallback Command**:
     ```powershell
     Remove-Item -Path "wp-content/uploads/cei-exports/*.json" -Force
     ```

2. **Database Migration Log Cleaning (`wp_ajax_cei_clear_logs`)**:
   - **Dashboard Control**: Click the **Wipe Database Logs** button inside the Logs & Maintenance tab.
   - **Operation**: Calls `CEI_Logger::clear()` to delete the option database log, and executes a prepared SQL query:
     `DELETE FROM wp_options WHERE option_name LIKE 'cei_job_%'`
     to drop all active and historic background job records.
   - **Security**: Validates the `cei_clear_logs` action nonce and restricts execution to users with `manage_options` capability.
   - **System Fallback Query**:
     ```sql
     DELETE FROM wp_options WHERE option_name = 'cei_event_log' OR option_name LIKE 'cei_job_%';
     ```

### 3. Completed Job Options Purger & UI State Transition
- **`new=1` URL Trigger**:
  - **Operation**: Upon job completion, the JavaScript polling handler (`cei-admin.js`) forces a browser redirect to the URL `admin.php?page=cei-dashboard&tab={export|import}&new=1`.
  - **Processing**: The tab rendering system (`CEI_Admin_Render_Tabs_Trait::render_export_tab` and `render_import_tab`) detects the query parameter `$_GET['new']`.
  - **DB Purge**: The server-side purger automatically triggers `CEI_Job::get_jobs()` to load all completed jobs of the given type and calls `$job->delete()` to permanently remove their `cei_job_{uuid}` option keys from the `wp_options` table.
  - **Result**: The dashboard workspace resets permanently to a clean state, restoring standard input forms, removing all modal notices, and achieving a 100% notice-free interface.

- **Physical Fallback Streaming Strategy**:
  - **Mechanism**: Although the completed job option is deleted from the database to maintain option sanity, the generated JSON export remains physically stored on disk inside the `/wp-content/uploads/cei-exports/` uploads directory.
  - **Download Link**: The persistent "Activity Tracker" sidebar renders nonced links using `wp_nonce_url()`.
  - **AJAX Download Fallback**: When the download endpoint receives the request, if the `cei_job_{uuid}` option has already been purged by the `new=1` trigger, it falls back to parsing the first 8 characters (`short_id`) of the UUID v4 from the request, verifies that the path matches the physical file `export-{short_id}.json` in `/wp-content/uploads/cei-exports/`, and streams the file directly to the browser.

---

## 2. Cron Events Structure

CEI integrates deeply with WordPress native Cron (`wp-cron.php`) to execute programmatic batching. It registers two distinct cron hooks:

### 1. `cei_process_batch` (Single-Event Chain)
- **Schedule**: Scheduled dynamically as a single (one-off) event whenever a job is created or a batch is processed.
- **Offset**: Scheduled to run in `+5 seconds` (`time() + 5`) from the current execution tick.
- **Stateless Chain**: Each execution tick loads the active job, imports/exports one batch size (default 50), deletes its processed chunk file (on import), and schedules the *next* single `cei_process_batch` event if more records remain. Once complete, it terminates the chain and reschedules nothing.
- **Cancellation**: Deactivating the plugin does not automatically clear active one-off ticks, but the next tick will exit immediately since the plugin files are no longer loaded.

### 2. `cei_prune_logs` (Daily Recurring Cron)
- **Schedule**: Scheduled as a daily recurring event during plugin activation (`CEI_Plugin::activate()`).
- **Callback**: Executes `CEI_Logger::prune()` to keep the event log option under 100 records.
- **Clean Up**: The recurring schedule is unscheduled during plugin deactivation (`CEI_Plugin::deactivate()`), keeping the system clean.

### 3. Cron Cancellation & Safe Abort Handler (`wp_ajax_cei_cancel_cron`)
- **Hook**: Registered as a secure, privileged AJAX controller (`wp_ajax_cei_cancel_cron`).
- **AJAX Endpoint**: `cei_cancel_cron`
- **Dynamic Action-Specific Nonces**: To prevent CSRF, each cancel trigger enqueues a dedicated nonce dynamically hashed using the specific target task name:
  - `cei_cancel_cron_cei_prune_logs` for log pruning tasks.
  - `cei_cancel_cron_cei_process_batch` for active migration background workers.
  These are verified using `check_ajax_referer( 'cei_cancel_cron_' . $cron_name, 'nonce' )`.
- **Event Unscheduling**: Calls WordPress native `wp_next_scheduled( $cron_name )` to retrieve the next event timestamp, followed by `wp_unschedule_event( $timestamp, $cron_name )` to cleanly purge it from the system schedules.
- **Fail-Safe Job Abort**: When the `cei_process_batch` event is unscheduled during an active migration:
  1. The handler queries the currently active migration job (`CEI_Job::get_active()`).
  2. If found, it programmatically updates the job's database status attribute to `failed`.
  3. Deletes any physical chunk slices remaining in the temporary directory to prevent stale files.
  4. Records a detailed error event to the database logger: `"Job execution cancelled by administrator via WP-Cron manager."`
  This halts any ongoing background loops immediately and returns the frontend polling dashboard to a safe, idle state.
- **WP-CLI Override Command**: While the dashboard provides a convenient UI, administrators can bypass the AJAX hook entirely using the WP-CLI command line. Run the following overrides directly in the terminal:
  ```bash
  # Delete daily log pruning scheduler
  wp cron event delete cei_prune_logs

  # Delete active migration background processing queue
  wp cron event delete cei_process_batch
  ```

### 4. Active Migration Manual Cancellation Handler (`wp_ajax_cei_cancel_active_migration`)
- **Hook**: Registered as a secure, privileged AJAX handler (`wp_ajax_cei_cancel_active_migration`).
- **Endpoint**: `cei_cancel_active_migration`
- **Security & Nonce Verification**: Performs an action-specific nonce handshake using `check_ajax_referer( 'cei_cancel_active_migration', 'nonce' )` and checks user capabilities with `current_user_can( 'manage_options' )` to prevent unauthorized execution.
- **Graceful Termination Pipeline**:
  1. **Job Identification**: Calls `CEI_Job::get_active()` to retrieve the currently active import or export process option structure.
  2. **Job Failure Flagging**: Updates the active job status to `failed` and records a user-facing error message: `"Migration manually cancelled by administrator."` inside the `$active_job->progress['errors']` array, flushing changes immediately using `$active_job->save()`.
  3. **WP-Cron Execution Unschedule**: Queries the system schedule for `cei_process_batch`. If scheduled, retrieves the next scheduled timestamp with `wp_next_scheduled( 'cei_process_batch' )` and calls `wp_unschedule_event()` to terminate the automatic cron loop.
  4. **Temporary Chunk Cache Pruning**: Resolves the chunk directory `/wp-content/uploads/cei-imports/chunks/` on the filesystem. Builds a secure glob pattern filter using the job ID: `/wp-content/uploads/cei-imports/chunks/{active_job_id}-chunk-*.json`. Sweeps the directory by looping through all matching chunks and calling `wp_delete_file()` to clear temporary cache resources.
  5. **Audit Logging**: Logs the administrative cancellation event in the serialized `cei_event_log` database options table.

---

## 3. Database Options Schema

CEI does **not** create custom tables. It stores settings, jobs, and audit trails within the native WordPress `wp_options` table. Below are the registered keys, data types, and values:

### `cei_enabled_post_types`
- **Type**: `serialized array`
- **Purpose**: Stores the post types selected in the Settings tab.
- **Default**: All public post types except `attachment`.
- **Structure**: `a:2:{i:0;s:4:"post";i:1;s:4:"page";}`

### `cei_default_strategy`
- **Type**: `string`
- **Purpose**: Establishes the default behavior for post conflicts on import.
- **Values**: `skip` (default), `update`, `duplicate`.

### `cei_batch_size`
- **Type**: `integer`
- **Purpose**: Determines the record batch size processed per cron tick.
- **Range**: `10` to `500` (default `50`).

### `cei_event_log`
- **Type**: `serialized array`
- **Purpose**: Audit trail list of the 100 most recent import/export actions.
- **Structure**:
  ```php
  array(
      array(
          'id'         => 1,
          'user_id'    => 1,
          'user_name'  => 'Administrator',
          'action'     => 'import',
          'status'     => 'success',
          'summary'    => array( 'total' => 25, 'imported' => 25, 'failed' => 0 ),
          'created_at' => '2026-06-01 12:00:00'
      )
  )
  ```

### `cei_job_{uuid}`
- **Type**: `serialized array`
- **Purpose**: State storage for background jobs.
- **Lifecycle**: Cleared automatically on background job completion by the JS polling auto-redirect (`new=1` trigger). The server-side purger detects this parameter and deletes the matching option from the database immediately. It can also be deleted via custom administration or WP-CLI commands. If manually cancelled via the **"Force Stop & Cancel Migration"** banner or the WP-Cron scheduler cancellation hooks, the job's `status` value is immediately set to `failed` in the database, preserving error lists for troubleshooting before being unscheduled.
- **Structure**:
  ```php
  array(
      'id'         => '8e36780c-ea1f-4efc-8062-817ab3de520b',
      'type'       => 'export',
      'status'     => 'completed',
      'config'     => array( ... ),
      'progress'   => array( ... ),
      'created_at' => '2026-06-01 12:30:00',
      'updated_at' => '2026-06-01 12:30:45'
  )
  ```

---

## 4. Next-Generation Extensibility Guide

CEI features a hookable **Registry Pattern** allowing third-party developers to extend the export/import pipeline to support custom database tables, custom schemas, and data transformations.

### 1. Registering a Custom Data Provider
To handle data stored in custom database tables, ACF fields, or external services alongside standard post fields, register a custom class extending `CEI_Data_Provider`:

```php
// Step 1: Hook into the provider registration action
add_action( 'cei_register_providers', 'my_custom_register_provider' );

function my_custom_register_provider( $registry ) {
    $registry->register( new CEI_User_Assignment_Provider() );
}

// Step 2: Implement the Data Provider class
class CEI_User_Assignment_Provider extends CEI_Data_Provider {

    public function get_id(): string {
        return 'user_assignments'; // Unique key (will appear in JSON data under 'custom.user_assignments')
    }

    public function get_label(): string {
        return __( 'User Assignments', 'custom-export-import' );
    }

    public function get_description(): string {
        return __( 'Export/Import custom team member post assignments.', 'custom-export-import' );
    }

    // Return data for the post ID to be bundled in the JSON package
    public function export( int $post_id ): array {
        global $wpdb;
        $rows = $wpdb->get_results(
            $wpdb->prepare( "SELECT user_id, role FROM {$wpdb->prefix}post_assignments WHERE post_id = %d", $post_id ),
            ARRAY_A
        );
        return $rows ? $rows : array();
    }

    // Write your data back to the database during import
    public function import( int $post_id, array $data ): void {
        global $wpdb;
        // Clean old records first
        $wpdb->delete( "{$wpdb->prefix}post_assignments", array( 'post_id' => $post_id ), array( '%d' ) );
        
        // Insert new records
        foreach ( $data as $row ) {
            $wpdb->insert(
                "{$wpdb->prefix}post_assignments",
                array(
                    'post_id' => $post_id,
                    'user_id' => absint( $row['user_id'] ),
                    'role'    => sanitize_text_field( $row['role'] ),
                ),
                array( '%d', '%d', '%s' )
            );
        }
    }

    public function validate( array $data ): bool {
        return is_array( $data );
    }
}
```

### 2. Registering a Custom Data Transformer
Transformers process the compiled JSON structure during export or import. Use transformers to encrypt data, filter fields, or map values. Extend `CEI_Transformer`:

```php
// Step 1: Hook into the transformer registration hook
add_action( 'cei_register_providers', function( $registry ) {
    $registry->register_transformer( new CEI_Data_Anonymizer_Transformer() );
} );

// Step 2: Implement the Transformer class
class CEI_Data_Anonymizer_Transformer extends CEI_Transformer {

    public function transform( array $entry, array $context ): array {
        $direction = $context['direction'] ?? 'export';
        
        // Anonymize sensitive fields on export
        if ( 'export' === $direction ) {
            if ( isset( $entry['meta']['billing_phone'] ) ) {
                $entry['meta']['billing_phone'] = 'REDACTED';
            }
        }
        
        return $entry;
    }
}
```

### 3. Modifying Pipeline Execution
Use standard WordPress hooks to alter the behavior of existing providers:

```php
// Filter WP_Query args to only export posts modified after a specific date
add_filter( 'cei_export_query_args', function( $query_args ) {
    $query_args['date_query'] = array(
        array(
            'after' => '2026-01-01',
            'inclusive' => true,
        ),
    );
    return $query_args;
} );

// Bypass the native media downloader by returning a pre-existing media file ID
add_filter( 'cei_import_attachment', function( $result, $file_url, $post_id ) {
    if ( str_contains( $file_url, 'default-placeholder.png' ) ) {
        return 12; // ID of the existing default placeholder media
    }
    return $result;
}, 10, 3 );
```
