<!--suppress SqlNoDataSourceInspection -->
# Gallery thumbnails

Every gallery image gets a thumbnail stored next to the file, with `_thumb` before the extension:

```
1/a/2/b/3/c/1a2b3c…/123.jpg        original
1/a/2/b/3/c/1a2b3c…/123_thumb.jpg  thumbnail
```

`GalleryUtils::getThumbPath()` builds the path. The item gets `is_thumb_generated`, and its `small` URL
(`GalleryItemResultSet`, `GalleryHelper::SIZE_THUMB`) points to the thumbnail. Items without one keep the
original file as `small`.

| Class                                         | Role                                                              |
|-----------------------------------------------|-------------------------------------------------------------------|
| `Gallery\Thumb\ThumbGenerator`                | one local file: Imagick                                           |
| `Gallery\Thumb\GalleryThumbGenerator`         | gallery items in the storage, batches, lock, `is_thumb_generated` |
| `Gallery\Thumb\ThumbConfig`                   | settings, from `sovic_cms.gallery.thumb`                          |
| `Command\GenerateGalleryThumbsCommand`        | `gallery:generate-thumbs`                                         |
| `Controller\Admin\Api\Web\GalleryController`  | `thumbs` (POST, one batch)                                        |

## How a thumbnail is made

1. Only `jpg`, `jpeg`, `png`, `webp` and `gif` (first frame). Images above `max_pixels` are skipped.
2. JPEGs are decoded at a reduced scale (`jpeg:size`, twice the thumbnail size), which is faster and uses less memory.
3. CMYK is converted to sRGB, the EXIF orientation is applied to the pixels.
4. Downscaled with Lanczos to fit `max_width` × `max_height` (aspect ratio kept, never upscaled), then lightly
   sharpened (`sharpen`).
5. EXIF / IPTC / XMP are removed unless `keep_exif` is set. The ICC color profile is always kept, so Adobe RGB photos
   keep their colors.
6. Re-encoded in the original format: JPEG progressive with 4:2:0 Chroma subsampling, WebP method 6, PNG compression
   level 9.

## When thumbnails are generated

- **Upload**: right after the file is stored, from the local upload (no download). Needs `enabled` and a
  `GalleryThumbGenerator` passed to the gallery: `GalleryManager::setThumbGenerator()` or
  `Gallery::setThumbGenerator()`. The admin upload API and the `post:create`, `post:add-to-gallery`,
  `page:add-to-gallery` commands pass it. A failure is logged and does not fail the upload, the command picks the
  image up later.
- **Admin**: the full gallery partial (`admin/partials/gallery.html.twig`, not `simple`) has a
  "Přegenerovat náhledy" button above the items. It regenerates the thumbnails of all images of the gallery:
  `POST /admin/api/{model}/{modelId}/gallery/{galleryName}/thumbs` with `{"after_id": null}`, repeated with
  `after_id` = `last_id` until `pending` is 0. The previews switch to the new thumbnails (`?v=` against the cache).
  `409` with `api.thumbs_running` when another batch of the gallery is running.
- **Command**, for images uploaded before this feature, or when a thumbnail failed:

```shell
php bin/console gallery:generate-thumbs [--limit=100] [--before-id=N] [--gallery=ID] [--force] [--dry-run]
```

- Images without a thumbnail, **newest first** (by id, descending), at most `--limit` (default 100).
- `--before-id` continues below an id. The command prints the last id it processed.
- `--gallery` processes one gallery only.
- `--force` also regenerates existing thumbnails, e.g. after changing the size or quality.
- `--dry-run` only lists the images.

The original files are never changed. Deleting an item also deletes its thumbnail.

## Configuration

Defaults are for a photo website, sharp on HiDPI screens:

```yaml
sovic_cms:
    gallery:
        thumb:
            enabled: true          # generate on upload
            max_width: 1200        # the thumbnail fits max_width × max_height
            max_height: 1200
            jpeg_quality: 88
            webp_quality: 88
            sharpen: true          # light unsharp mask after downscaling
            keep_exif: false       # the ICC profile is always kept
            max_pixels: 60000000   # width × height, 0 = no limit
            batch_size: 10         # images per admin request
```

## Database

New column `gallery_item.is_thumb_generated`. Add it in the app's migration:

```sql
ALTER TABLE gallery_item ADD is_thumb_generated TINYINT(1) DEFAULT 0 NOT NULL;
```

## Upload order

When several files are uploaded at once, the uploader (`upload.js`) numbers each file by its position at the moment
it is added (the order of the dropped / selected files). A new batch starts after the items already in the grid.
The position is sent with the upload (`position`, 0-based) and stored as the item's `sequence` (position + 1).
Each card is inserted at its own position, so items keep the uploader order even though parallel uploads finish in
any order. Items with the same `sequence` are ordered by id (`GalleryItemRepository::findByGallery()`).
