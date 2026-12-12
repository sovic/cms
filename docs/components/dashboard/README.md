# Dashboard cards

Cards for the admin dashboard, based on Keen card and list widgets: KPI tiles with a big number, and section cards with
links to admin pages. Texts are in Czech, passed in by the host application.

| Template                                      | Shows                                                         |
|-----------------------------------------------|---------------------------------------------------------------|
| `@CmsBundle/admin/macros/dashboard.html.twig` | macros `stat` (KPI tile), `section` (links card), `card` (legacy) |

No CSS or JS to include: all classes are part of the admin theme (`style.bundle.css`), Keen icons of
`plugins.bundle.css`. Tooltips (`stat` option `tooltip`) need the admin's usual Bootstrap tooltip init.

Every card has `h-100`: put cards in a row with gutters, so cards in one row have the same height and no extra margin
is needed.

A `stat` tile needs about 250 px of width for longer values (`12 345,67 GB`): use `col-sm-6 col-xl-4` (three per
row), not `col-xl-2`.

## `stat(value, label, options = {})`

| Parameter                | Type                 | Default     | Description                                                     |
|--------------------------|----------------------|-------------|-----------------------------------------------------------------|
| `value`                  | string\|int          |             | Value, already formatted (`number_format`, units).              |
| `label`                  | string               |             | Short description below the value.                              |
| `options.icon`           | string\|null         | `null`      | Icon class, shown in a colored symbol above the value.          |
| `options.color`          | string               | `primary`   | Theme color of the icon, badge and progress bar.                |
| `options.highlight`      | bool                 | `false`     | Value and dashed border in `color`, for a value needing attention. |
| `options.badge`          | string\|null         | `null`      | Small badge in the icon row, right (`+12 za 24 hod`).           |
| `options.badge_color`    | string\|null         | `color`     | Badge color.                                                    |
| `options.hint`           | string\|null         | `null`      | Muted line at the bottom.                                       |
| `options.progress`       | int\|float\|null     | `null`      | 0–100, renders a progress bar (clamped).                        |
| `options.progress_label` | string\|null         | `null`      | Text above the progress bar, left.                              |
| `options.url`            | string\|null         | `null`      | Whole card is a link, lifts on hover.                           |
| `options.tooltip`        | string\|null         | `null`      | Info icon with a tooltip next to the label.                     |

## `section(title, subtitle = null, links = [], options = {})`

| Parameter             | Type          | Default   | Description                                   |
|-----------------------|---------------|-----------|-----------------------------------------------|
| `title`               | string        |           | Section title.                                |
| `subtitle`            | string\|null  | `null`    | Muted line below the title.                   |
| `links`               | array         | `[]`      | Rows, see below.                              |
| `options.icon`        | string\|null  | `null`    | Icon class, shown in a solid colored symbol.  |
| `options.color`       | string        | `primary` | Color of the section icon and of row hover.   |

Link row keys: `label` (string), `url` (string), `icon` (optional icon class), `description` (optional muted text),
`count` (optional number badge, hidden when empty or `0`), `count_color` (badge color, default `primary`), `target`
(optional link target, e.g. `_blank` for external links, which also adds `rel="noopener noreferrer"`).

## `card(title, subtitle = null, buttons = '')` — legacy

Big colored card with `.btn-dashboard` buttons. Kept for existing dashboards, use `section` for new ones.

## Usage

```twig
{% import '@CmsBundle/admin/macros/dashboard.html.twig' as dashboard %}

<div class="row g-5 g-xl-8 mb-5 mb-xl-8">
    <div class="col-12 col-sm-6 col-xl-4">
        {{ dashboard.stat(stats.total_users|number_format(0, ',', ' '), 'Uživatelů celkem', {
            icon: 'ki-outline ki-people',
            badge: '+' ~ stats.users_today ~ ' za 24 hod',
            badge_color: 'success',
            url: path('admin:user:list'),
        }) }}
    </div>
    <div class="col-12 col-sm-6 col-xl-4">
        {{ dashboard.stat(stats.queue_count, 'Ve frontě převodu', {
            icon: 'ki-outline ki-time',
            color: stats.queue_count > 0 ? 'warning' : 'success',
            highlight: stats.queue_count > 0,
        }) }}
    </div>
</div>

<div class="row g-5 g-xl-8">
    <div class="col-12 col-md-6 col-xl-4">
        {{ dashboard.section('Zprávy', 'kontaktní formulář, hlášení', [
            {label: 'Všechny zprávy', url: path('admin:contact-message:list'), icon: 'ki-outline ki-sms'},
            {label: 'Nevyřešené', url: path('admin:contact-message:list', {search: 'unresolved'}), icon: 'ki-outline ki-notification-status', count: stats.unresolved_messages, count_color: 'danger'},
        ], {icon: 'ki-outline ki-message-text-2', color: 'info'}) }}
    </div>
</div>
```
