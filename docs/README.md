# Documentation

## Components

Reusable Twig components for host application templates, see [components/README.md](components/README.md).

- [Danger zone](components/danger-zone/README.md) – red card with irreversible actions (delete) on admin pages
- [Detail tabs](components/detail-tabs/README.md) – admin detail page navigation tabs, overflow in a dropdown
- [Geography maps](components/geography/README.md) – CZ regions and districts SVG maps
- [Help guide](components/help-guide/README.md) – step-by-step user guides (návody) in the admin help

## Admin styling

- [Buttons with an icon](admin-buttons.md) – `.btn` with an `<i>` icon is a flex container, the icon lines up with the text

## Features

- [AI page assistant](ai-page-assistant.md) – Claude-powered HTML assistant in page edit
- [AI email template assistant](ai-email-assistant.md) – subject and body of email templates
- [Email attachments](email-attachments.md) – gallery files attached to emails (`EmailManager`), template attachments
- [Gallery optimizer](gallery-optimizer.md) – downscale and recompress gallery images (admin button, `gallery:optimize`)
- [Users](user.md) – user entities, roles, sign up / in pages, authenticator, `user:*` commands (formerly
  `sovic/user-bundle`), security overview and app checklist, migration steps for host apps
- [Gallery thumbnails](gallery-thumbs.md) – `<file>_thumb.<ext>` on upload, admin button, `gallery:generate-thumbs`;
  upload order of multiple files
