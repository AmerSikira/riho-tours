# Arrangement website content

Open **Web stranica** to find an existing arrangement by name or code and edit its website content. The arrangement edit screen also links to this editor. Website content has one record per arrangement and saves independently of operational dates, packages, prices, and active status.

The editor supports a unique slug, title, rich short and long descriptions, ordered itinerary days, separate included/excluded items and optional excursions, a main image, image/video gallery, multiple categories, and tags. Categories and tags are reusable names selected from existing content or added inline. Existing operational travel plans and arrangement images remain available in the original arrangement form.

**Sačuvajte draft** saves or unpublishes content. **Objavite** publishes it. Only published website content is included in the authenticated API's arrangement listing and detail responses, under `website_content`. A draft produces `website_content: null`; the existing operational arrangement API fields retain their current behavior. Publication does not create a public route or bypass API token and domain restrictions.

`website_content` includes `title`, `slug`, HTML `short_description` and `long_description`, ordered `itinerary` objects (`title`, HTML `description`), HTML string arrays `included_items`, `excluded_items`, and `excursions`, string arrays `categories` and `tags`, `status`, `main_image_url`, and `gallery_media` objects (`path`, `type`, `url`). Rich text formatting is sanitized on save. Uploaded media is stored on the public disk; SVG uploads are rejected. Main images are limited to 10 MB; gallery files to 20 MB each, accepting JPEG, PNG, WebP, GIF, MP4, and WebM. Removed or replaced website media is deleted after saving, while failed saves clean up new uploads.

Run `php artisan migrate` and ensure `php artisan storage:link` is configured during deployment. Build frontend assets with `npm run build`. Editing and searching require the existing arrangement editing permission. The focused feature tests are in `tests/Feature/Aranzmani/WebsiteContentTest.php`.
