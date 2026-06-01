# CPT Export & Import — How To Use It

## What Was Built

This plugin lets you take all the content from your WordPress site — posts, pages, custom post types, images, categories, tags, and custom fields — and save it to a single JSON file (that's just a structured text file). You can then take that file and put all that content back into the same site or a different WordPress site.

Think of it like a "save game" for your content. You can back up a specific post type, move content between sites, or create test copies of your data.

## How To Export Data

Exporting means taking content *out* of WordPress and saving it to a file.

1. Log in to your WordPress admin at `yoursite.com/wp-admin`
2. Go to **Tools → Export CPT Data** in the left menu
3. You'll see a list of content types (Posts, Pages, and any custom post types your site has). Check the boxes for what you want to export
4. You'll also see a list of **data providers**. The "Core Post Data" option is always selected — this exports titles, content, images, categories, and custom fields. Leave it checked
5. Click **Start Export**
6. A progress bar will appear and update automatically every few seconds. You can safely navigate away or reload the page
7. When it finishes, you'll see a **Download JSON** button. Click it to save the file to your computer

**Tip for large sites:** If you have thousands of posts, the export runs in the background in small batches. You don't need to wait at your computer — the progress page will update automatically.

## How To Import Data

Importing means taking a previously-exported JSON file and putting its content *into* WordPress.

1. Log in to your WordPress admin
2. Go to **Tools → Import CPT Data**
3. Click **Choose File** and select the JSON file you exported earlier
4. Choose an **import strategy**:
   - **Skip** (recommended) — If a post with the same web address (slug) already exists, leave it alone. This is the safest option
   - **Update** — If a post with the same slug exists, overwrite it with the data from the file
   - **Duplicate** — Always create a new copy, even if the slug already exists. New copies get a slightly different slug
5. **Dry Run** — Check this box if you want to see what *would* happen without actually changing anything. This is great for testing
6. Click **Start Import**
7. A progress bar will update automatically. When it finishes, you'll see a summary: how many were imported, updated, skipped, or had errors

## What Are "Providers"?

Providers are add-on data handlers. Think of each provider as a specialist that knows how to read and write one type of data.

The plugin comes with one provider built in:
- **Core Post Data** — handles post titles, content, excerpts, dates, menu order, custom fields (including ACF fields), featured images, categories and tags, and file attachments

If a developer needs to add support for data stored in custom database tables (for example, a booking plugin that stores reservations in its own table), they can create a new provider. This keeps the plugin clean and lets you add exactly the data handling you need.

**To add a new provider:** A developer would write a small amount of code and it would automatically appear as a checkbox on the export and import pages.

## Background Processing Explained

Exporting and importing can take a while if you have a lot of content. Rather than making you wait on one page (and risking a timeout), the plugin works in the background using WordPress's built-in task system.

Here's how it works:
1. You click "Start Export" or "Start Import"
2. The plugin saves your request as a "job" and gets to work in small batches — 50 items at a time
3. Every few seconds, WordPress's background task runner processes the next batch
4. The page updates automatically so you can watch the progress
5. When it's done, you see the result

If you close the browser window, the job keeps running. When you come back later, the page will show the completed result.

**If the job seems stuck:** WordPress's background task system needs a visitor to trigger it. If you have low traffic, the job may pause. Just visit any page on your site to give it a nudge, or use a plugin like "WP Crontrol" to make sure tasks are running.

## Settings Page

Go to **Settings → CPT Export & Import** to configure:

- **Enabled Post Types** — Choose which content types appear on the export page. Uncheck types you never need to export
- **Default Import Strategy** — Choose what happens by default when importing content that already exists. "Skip" is safest
- **Batch Size** — How many items to process in each batch. Larger numbers (like 200) finish faster but use more memory. Smaller numbers (like 10) are gentler on your server. Default is 50

## Advanced: WP-CLI (for developers)

If you have command-line access to your server, you can run exports and imports from the terminal:

```bash
# Export all content
wp cei export

# Import a file
wp cei import ./my-export.json

# Preview an import without making changes
wp cei import ./my-export.json --dry-run
```

This is useful for automated backups or moving content between servers.

## Advanced: REST API (for developers)

External applications can trigger exports and imports via the REST API at:
`https://yoursite.com/wp-json/cei/v1/export`

This requires authentication (application password or similar). See your developer for details.

## If Something Looks Wrong

| What you see | What to do |
|---|---|
| Export says "No post types enabled" | Go to **Settings → CPT Export & Import** and check the boxes for the content types you want |
| Import fails with "Invalid JSON" | Make sure the file was created by this plugin's export. Other JSON files won't work |
| "Upload failed" message | The file might be too large. Check your server's upload size limit in Settings → Media, or ask your host to increase it |
| Progress bar stuck at 0% | The background processor needs a site visitor to trigger the next batch. Reload the page or visit another page on your site |
| Import says items were skipped | Those posts already exist on your site with the same web address (slug). Use "Update" strategy instead if you want to overwrite them |
| Featured images not showing after import | The images are re-downloaded from the original site's URLs. If the original site is no longer online, images won't be available |

## What To Tell Your Next Developer

- This site uses the **CPT Export & Import** plugin for content migration
- Custom data providers can be registered via the `cei_register_providers` action to handle non-standard data sources
- All job state is stored in `wp_options` — no custom database tables were created
- Export files are saved to `wp-content/uploads/cei-exports/` (protected from public access)
- Import files are saved to `wp-content/uploads/cei-imports/`
- The plugin has WP-CLI commands (`wp cei`) and REST API endpoints (`/wp-json/cei/v1/`) for headless operation

---
Security: APPROVED | QA: APPROVED | Version: 1.0.0
