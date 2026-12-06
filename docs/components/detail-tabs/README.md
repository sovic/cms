# Detail tabs

Navigation tabs of an admin detail page (file, user, …), each tab links to another page of the same record. The tabs
stay on one row: the ones that do not fit are moved to a `…` dropdown at the end of the row, the current tab always
stays visible.

| Part                                                  | Role                                          |
|-------------------------------------------------------|-----------------------------------------------|
| `@CmsBundle/admin/macros/detail.html.twig` → `tab()`  | one tab, `active` when its url is the current |
| `src/Resources/public/css/detail-tabs.css`            | one-row layout, dropdown button               |
| `src/Resources/public/js/detail-tabs.js`              | collapses the tabs that do not fit            |

CSS and JS are loaded by `@CmsBundle/admin/base.html.twig` on every admin page and work only on the opt-in markup
below, nothing to include in the host template.

Only for links to other pages. Tabs switching panes within one page (`data-bs-toggle="tab"`) use the `tabs()` macro of
`@CmsBundle/admin/macros/layout.html.twig` and `js/tabs.js`.

## Parameters

`detail.tab(label, route_path, current_path)`

| Parameter      | Type   | Description                                                             |
|----------------|--------|-------------------------------------------------------------------------|
| `label`        | string | Tab text.                                                               |
| `route_path`   | string | Tab url, `path(...)`.                                                   |
| `current_path` | string | Current url, `app.request.pathInfo`. Tab is `active` when equal.        |

## Usage

```twig
{% import '@CmsBundle/admin/macros/detail.html.twig' as detail %}

{% block tabs %}
    {% set current_path = app.request.pathInfo %}
    {# tabs that do not fit collapse into a dropdown, see js/detail-tabs.js #}
    <nav class="detail-tabs mb-8" aria-label="Sekce souboru">
        <ul class="nav nav-custom nav-tabs nav-line-tabs nav-line-tabs-2x border-0 fs-4 fw-semibold">
            {{ detail.tab('Obecné', path('admin:file:detail-edit', {'id': file.id}), current_path) }}
            {{ detail.tab('Storage', path('admin:file:detail-storage', {'id': file.id}), current_path) }}
            {{ detail.tab('Titulky', path('admin:file:detail-gallery', {'id': file.id, 'galleryName': 'subtitles'}), current_path) }}
            {{ detail.tab('Sledující', path('admin:file:detail-links', {'id': file.id}), current_path) }}
            {{ detail.tab('Komentáře', path('admin:file:detail-comments', {'id': file.id}), current_path) }}
        </ul>
    </nav>
{% endblock %}
```

Full detail layout (sidebar, `tabs` and `tab_content` blocks): `templates/artifacts/detail.html.twig`.

### Markup rules

- `<nav class="detail-tabs">` is the opt-in hook for the CSS and JS. Without it the tabs are plain theme tabs and wrap
  to more rows.
- `aria-label` names the record sections (`Sekce souboru`, `Sekce uživatele`), in Czech.
- The `<ul class="nav …">` must be a direct child of the `<nav>`, and contain only `detail.tab()` items.
- Keep the `ul` classes as above, the line tabs style of the theme.
- One `<nav class="detail-tabs">` per detail page; spacing below it is `mb-8` on the `<nav>`, not on the `<ul>`.
- Tabs are matched on the exact path, so every detail page must have its own url (a tab with query parameters is never
  `active`).

## JS behavior

- Measures the row on load, on resize of the `<nav>` and after web fonts load; the last non-current tabs move to the
  dropdown until the row fits. If only the current tab is left and still does not fit, its label is truncated with an
  ellipsis (`is-truncated` class).
- Removes the `role="tab"` / `role="presentation"` of the macro (these are page links, not ARIA tabs) and sets
  `aria-current="page"` on the current tab.
- Keeps the keyboard focus on resize, and hides the fixed `#back-to-top` link while it overlaps the tabs.
- Without JS the row scrolls horizontally.
