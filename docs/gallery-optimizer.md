# Gallery optimizer

Downscales and recompresses the images of a gallery in place. Started from the admin gallery ("Optimalizovat
obrázky") or with the `gallery:optimize` command.

**The original files are overwritten** (same storage path and URL), there is no backup. Both entry points ask for
confirmation.

| Class                                         | Role                                                              |
|-----------------------------------------------|-------------------------------------------------------------------|
| `Gallery\Optimizer\ImageOptimizer`            | one local file: Imagick + command line tools                      |
| `Gallery\Optimizer\GalleryOptimizer`          | gallery items in the storage, batches, lock, entity updates       |
| `Gallery\Optimizer\ImageOptimizerConfig`      | settings, from `sovic_cms.gallery.optimizer`                      |
| `Gallery\Optimizer\ImageOptimizeStatus`       | result of one image                                               |
| `Command\OptimizeGalleryCommand`              | `gallery:optimize`                                                |
| `Controller\Admin\Api\Web\GalleryController`  | `optimize/status` (GET), `optimize` (POST, one batch)             |

## What happens to an image

1. Skipped without touching the file: other than `jpg`, `jpeg`, `png`, `webp`, `gif`, smaller than `min_filesize`,
   larger than `max_filesize` / `max_pixels`, animated PNG / WebP, CMYK.
2. The file is downloaded from the gallery storage (Flysystem, local or SFTP) to a temporary file.
3. Imagick applies the EXIF orientation to the pixels, downscales the image to fit `max_width` × `max_height`, and
   re-encodes it when needed:
   - JPEG: when rotated, downscaled, or the estimated source quality is above `jpeg_quality` (re-encoding a
     lower-quality JPEG would only make it larger). Progressive, 4:2:0 chroma subsampling.
   - WebP: always, with `webp_quality`.
   - PNG: when rotated or downscaled, compression level 9.
   - GIF: never (animations are kept), only gifsicle.
4. Command line tools, lossless except pngquant:
   - `jpegoptim --all-progressive`
   - `pngquant --quality=<min>-<max> --skip-if-larger` (when `png_lossy`), then `optipng -o2`
   - `gifsicle -O3`
5. The result replaces the original only when it is at least `min_savings_percent` smaller (a downscaled image
   whenever it is smaller). The item's `width`, `height`, `filesize` are updated, `is_optimized` is set.

Missing tools are skipped (logged at info level), Imagick alone still downscales and re-encodes. The admin
confirmation and the command list the missing ones.

### Metadata

With `keep_exif` (default) EXIF, IPTC and XMP stay in the file: author, copyright, camera and lens data of the
photographs. Without it they are removed. The ICC color profile is always kept, removing it shifts colors.

### Statuses

| Status        | Meaning                                         | `is_optimized` set |
|---------------|-------------------------------------------------|--------------------|
| `optimized`   | file replaced                                   | yes                |
| `no_savings`  | result not smaller enough, original kept        | yes                |
| `too_small`   | below `min_filesize`                            | yes                |
| `unsupported` | not an image, animated, CMYK                    | yes                |
| `too_large`   | above `max_filesize` / `max_pixels`             | no, retried        |
| `failed`      | error (storage, broken image), logged           | no, retried        |

Items with `is_optimized` are not picked again, except with `--force`.

## Requirements

- PHP extension `imagick` with JPEG, PNG, WebP and GIF support (already required by the package).
- `jpegoptim`, `pngquant`, `optipng`, `gifsicle` (Debian / Ubuntu packages of the same name). The `sovic-provision`
  repository installs them: `docker-web-dev/Dockerfile` and `ocean-server/provision/image-optimizers.sh`
  (server, or a running container: `docker exec -i -u root <container> bash -s < image-optimizers.sh`).
  The tools are looked up in `PATH` and in `/usr/local/bin`, `/usr/bin`, `/bin` (PHP-FPM clears `PATH`).
- `framework.lock` configured (one batch of a gallery at a time).

## Configuration

```yaml
sovic_cms:
    gallery:
        optimizer:
            max_width: 2560            # larger images are downscaled to fit max_width × max_height
            max_height: 2560
            jpeg_quality: 90
            webp_quality: 90
            png_lossy: true            # pngquant, false = lossless optipng only
            png_quality_min: 80        # pngquant range, the original is kept below min
            png_quality_max: 95
            keep_exif: true            # overridden by the admin setting, see below
            min_filesize: 102400       # bytes, smaller files are skipped
            max_filesize: 52428800     # bytes, 0 = no limit
            max_pixels: 60000000       # width × height, 0 = no limit
            min_savings_percent: 5
            batch_size: 5              # images per admin request
```

### Admin setting

`keep_exif` can be switched in the admin (Nastavení) with the setting `gallery` / `optimizer_keep_exif` (bool), it
overrides the configuration. The settings list edits existing rows only, create the row once:

```sql
INSERT INTO settings (project_id, `group`, `key`, value, description, type, is_template_enabled)
VALUES (NULL, 'gallery', 'optimizer_keep_exif', '1', 'Optimalizace obrázků: zachovat EXIF (autor, copyright, fotoaparát)', 'bool', 0);
```

Without the row the configuration value applies.

## Admin

The full gallery partial (`admin/partials/gallery.html.twig`, not `simple`) shows the "Optimalizovat obrázky" button
above the items:

1. `GET /admin/api/{model}/{modelId}/gallery/{galleryName}/optimize/status` – images waiting, installed tools,
   `keep_exif`, max dimensions.
2. Confirmation with the count, the max dimensions, EXIF handling and the missing tools.
3. `POST …/optimize` with `{"after_id": null}`, repeated with `after_id` = `last_id` of the previous response until
   `pending` is 0. Batches continue after the last processed id, an item that failed is not retried in the same run.
4. Optimized items get the new dimensions and their preview is reloaded (`?v=` – the URL did not change). Summary
   toast with the saved size, a warning when some failed.

`409` with `api.optimize_running` when another batch of the gallery is running.

## Command

```shell
php bin/console gallery:optimize <gallery-id>... [--dry-run] [--force] [--limit=N] [--yes]
```

- `--dry-run` reports what would happen, nothing is written, no confirmation.
- `--force` processes also images already optimized (e.g. after changing the quality).
- `--limit` max images per gallery.
- `--yes` skips the confirmation (scripts, cron). Without it, `--no-interaction` cancels the run.

## Notes

- Browsers and proxies may keep serving the cached original under the same URL until it expires.
- One admin batch downloads, processes and uploads `batch_size` images; the action raises the PHP time limit to
  300 s, keep the batch small enough for the web server timeout (nginx `fastcgi_read_timeout`, default 60 s).
