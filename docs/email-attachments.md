# Email attachments

Files attached to emails are gallery items, read from the `gallery.storage` filesystem as strings (a stream could not
be serialized for async sending).

## Template attachments

Every email template has an attachments gallery (`EmailTemplate::GalleryModelName`,
`EmailTemplate::AttachmentsGalleryName`), managed in the template edit. `EmailManager` attaches its files to every
message sent from the template, including test emails.

## Attaching files in the application

`EmailManager` exposes the same lookup and attach logic, so applications do not duplicate it:

| Method                                              | Returns                                                        |
|-----------------------------------------------------|----------------------------------------------------------------|
| `getAttachmentItems(Email $email)`                  | template attachments, `GalleryItem[]`                          |
| `getGalleryItems(string $model, int $modelId, string $galleryName)` | items of any gallery, `GalleryItem[]`           |
| `attachItems(Email $message, array $items)`         | `null`, or an error when a file is missing or cannot be read   |

Items come in gallery order, unfinished (temp) uploads are left out. Do not send the message when `attachItems()`
returns an error.

```php
$items = [
    ...$emailManager->getGalleryItems('invoice', $invoice->getId(), 'invoice'),
    ...$emailManager->getAttachmentItems($template),
];

$error = $emailManager->attachItems($message, $items);
if ($error !== null) {
    // do not send
}
```
