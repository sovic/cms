# Copy button

Icon button that copies a text, typically a public URL, to the clipboard. On success the icon changes to a check
mark and the tooltip says "Zkopírováno" for 2 seconds.

| Template                                     | Shows                       |
|----------------------------------------------|-----------------------------|
| `templates/admin/macros/clipboard.html.twig` | `copy_button()` icon button |

## Parameters

| Parameter | Type   | Default                   | Description                      |
|-----------|--------|---------------------------|----------------------------------|
| `text`    | string | —                         | Text copied to the clipboard.    |
| `title`   | string | `'Kopírovat do schránky'` | Tooltip and `aria-label`.        |
| `class`   | string | `''`                      | Extra CSS classes of the button. |

## Usage

```twig
{% import '@CmsBundle/admin/macros/clipboard.html.twig' as clipboard_macro %}

<div class="d-flex gap-2">
    <a class="btn btn-flex btn-sm btn-light-primary flex-grow-1" href="{{ post_public_url }}" target="_blank">
        <i class="bi bi-globe me-1"></i>
        Příspěvek na webu
    </a>
    {{ clipboard_macro.copy_button(absolute_url(post_public_url), 'Kopírovat odkaz na příspěvek') }}
</div>
```

## Wrapper markup

Without the macro, any element with the `copy-to-clipboard-source` class copies its `data-clipboard-text`. Without
that attribute it copies the text of the `.copy-to-clipboard-target` element in the same `.copy-to-clipboard`
wrapper, e.g. a value shown on a detail page:

```twig
<div class="copy-to-clipboard">
    <div class="fw-bold">
        ID
        <span role="button" class="copy-to-clipboard-source" title="Kopírovat ID"><i class="bi bi-copy"></i></span>
    </div>
    <div class="copy-to-clipboard-target">{{ user.id }}</div>
</div>
```

## JS

`admin.js` (loaded by the admin layout) handles every `.copy-to-clipboard-source` element on the page through
ClipboardJS from `plugins.bundle.js`, including elements added later. No init is needed.

After copying, for 2 seconds:

- a source with a `bi` icon shows a check mark instead of the icon, and its Bootstrap tooltip (if initialized) says
  "Zkopírováno",
- a source without an icon shows the text "Zkopírováno!" instead of its label.
