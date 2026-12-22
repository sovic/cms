# Help guide

Step-by-step user guide (návod) in the admin help: a summary of key facts, numbered steps on a Keen timeline, tables of
form fields with their rules, highlighted tips and a table of error messages. Meant for users who are not technically
advanced, the texts are in Czech.

| Template                                          | Shows                                                       |
|---------------------------------------------------|-------------------------------------------------------------|
| `@CmsBundle/admin/macros/guide.html.twig`         | macros `summary`, `part_title`, `fields`, `notice`, `errors`, `flow_node`, `flow_arrow`, `drawer_button` |
| `@CmsBundle/admin/help/guide-step.html.twig`      | one step (timeline item), used with `{% embed %}`           |
| `@CmsBundle/admin/help/index.html.twig`           | help page: tabs per section, item cards + selected item     |
| `@CmsBundle/admin/help/drawer.html.twig`          | one guide in a drawer on the right, opened by a button      |

No CSS or JS to include: timeline, notice and badge styles are part of the admin theme (`style.bundle.css`), Keen icons
of `plugins.bundle.css`, the summary grid of `custom.css`, all loaded by the admin layout.

## Help page items

The help page renders `sections`, each with `value`, `title` and `items` (typically a backed enum in the host
application). Inside a section tab the items are listed as cards on the left (icon, title, description); the selected
item is shown in a card on the right (title, content, link buttons in the footer). Pass only sections that have items
or a template, an empty section renders an empty tab.

| Key        | Type   | Description                                                                         |
|------------|--------|-------------------------------------------------------------------------------------|
| `question` | string | Item title, in the card and the content heading (HTML).                             |
| `answer`   | string | Short answer (HTML), for FAQ items.                                                 |
| `template` | string | Guide template, rendered instead of `answer` (`help/admin/guides/<name>.html.twig`). |
| `links`    | array  | Optional buttons in the card footer: `{route, params, label}`.                      |
| `icon`     | string | Optional icon class of the item card; default `ki-outline ki-book-open` for a `template`, `ki-outline ki-question-2` otherwise. |
| `description` | string | Optional one-line description below the title (plain text).                     |

```php
[
    'question' => 'Registrace nového člena přes veřejnou přihlášku',
    'template' => 'help/admin/guides/member-registration.html.twig',
    'links' => [
        ['route' => 'member_create', 'params' => [], 'label' => 'Otevřít přihlášku'],
    ],
],
```

A section can also set `template` to replace the whole accordion (e.g. API documentation).

## Help drawer

A guide can also be shown next to the page it describes, in a drawer on the right (the same drawer as the AI
assistant): e.g. for visitors filling in a public form, who do not see the help page. The drawer needs the Keen
`scripts.bundle.js`, loaded by the admin layout.

| Parameter   | Type   | Default              | Description                                          |
|-------------|--------|----------------------|------------------------------------------------------|
| `title`     | string | `Nápověda`           | Drawer heading.                                      |
| `template`  | string | (required)           | Guide template rendered in the drawer.               |
| `toggle_id` | string | `help-drawer-toggle` | Id of the opening button; change it for two drawers. |

```twig
{% import '@CmsBundle/admin/macros/guide.html.twig' as guide %}

{{ form_macro.card_header('Registrace člena', toolbar: guide.drawer_button()) }}
…
{% include '@CmsBundle/admin/help/drawer.html.twig' with {
    title: 'Nápověda k přihlášce',
    template: 'help/public/member-registration.html.twig',
} %}
```

### `guide.drawer_button(label = 'Nápověda', toggle_id = 'help-drawer-toggle')`

Button opening the drawer with the same `toggle_id`.

A guide for visitors describes only what they fill in and see, never the admin side.

## Parameters

### `guide.summary(items)`

| Parameter | Type  | Description                                                                 |
|-----------|-------|-----------------------------------------------------------------------------|
| `items`   | array | `{icon, label, value}`; `icon` = icon class, `value` = HTML. 3–4 items fit a row. |

The columns follow the width of the container, not of the window (CSS container query, `.guide-summary` in
`css/custom.css`): all items in one row from 900 px, two per row below, one per row under 400 px. The same guide fits
the help page and the drawer.

### `guide.part_title(title, description = null)`

Heading of a group of steps (`Zájemce vyplní přihlášku`, `Co se stane po odeslání`). `description` is HTML.

### `guide.fields(rows)`

| Key        | Type       | Description                                                                 |
|------------|------------|-----------------------------------------------------------------------------|
| `label`    | string     | Field label exactly as in the form.                                         |
| `required` | bool\|null | `true` → *Povinné*, `false` → *Nepovinné*, `null` → *Automaticky* (filled by the app), key omitted → no badge (content editor, an option of a list). |
| `rule`     | string     | Rules and tips (HTML).                                                      |

### `guide.notice(text, variant = 'primary', icon = 'ki-outline ki-information-5')`

`variant`: `primary` (tip), `warning` (pitfall), `success` (result of a step, icon `ki-outline ki-check-circle`),
`danger`, `info`. An unknown variant falls back to `primary`.

### `guide.errors(rows)`

`rows`: `{message, cause, fix}` — the exact message the user sees, its cause and the fix (`cause`, `fix` are HTML).

### `guide.flow_node(text, variant = 'neutral', icon = null)`

Box of a flow diagram drawn in HTML (process, state, e-mail, decision). `text` is HTML. `variant`: `primary`, `success`,
`warning`, `danger`, `info`, `neutral` (gray, default). Lay the boxes out with the Bootstrap grid: one column per
branch.

### `guide.flow_arrow(label = null, variant = null)`

Down arrow between two boxes, with an optional label badge (a condition or a result: `ANO`, `Úspěch`, `Neúspěch`).
`variant` is the badge color, neutral when empty.

```twig
{{ guide.flow_node('Pokus o platbu', 'neutral', 'ki-outline ki-credit-cart') }}
<div class="row g-4">
    <div class="col-6">
        {{ guide.flow_arrow('Úspěch', 'success') }}
        {{ guide.flow_node('Platba úspěšná', 'success') }}
    </div>
    <div class="col-6">
        {{ guide.flow_arrow('Neúspěch', 'danger') }}
        {{ guide.flow_node('Platba neúspěšná', 'danger') }}
    </div>
</div>
```

### `guide-step.html.twig`

| Parameter | Type              | Default   | Description                                                  |
|-----------|-------------------|-----------|--------------------------------------------------------------|
| `title`   | string            | `''`      | Step heading.                                                |
| `number`  | int\|string\|null | `null`    | Shown in the circle.                                         |
| `icon`    | string\|null      | `null`    | Icon class shown in the circle instead of the number.       |
| `variant` | string            | `primary` | Circle color: `primary`, `success`, `warning`, `danger`, `info`. |

Block `content`: the step body.

## Usage

```twig
{% import '@CmsBundle/admin/macros/guide.html.twig' as guide %}

<p class="fs-6 text-gray-700 mb-6">Co návod popisuje, kdo úkon dělá a jaký je výsledek.</p>

{{ guide.summary([
    {icon: 'ki-outline ki-geolocation', label: 'Kde', value: '<a href="' ~ path('member_create') ~ '">Přihláška</a>'},
    {icon: 'ki-outline ki-profile-user', label: 'Kdo', value: 'Správce odboru'},
    {icon: 'ki-outline ki-user-tick', label: 'Výsledek', value: 'Nový člen v odboru'},
]) }}

{{ guide.part_title('Vyplnění formuláře', 'Pole označená <span class="text-danger">*</span> jsou povinná.') }}

<div class="timeline timeline-border-dashed">
    {% embed '@CmsBundle/admin/help/guide-step.html.twig' with {number: 1, title: 'Osobní údaje'} %}
        {% block content %}
            {% import '@CmsBundle/admin/macros/guide.html.twig' as guide %}
            <p class="mb-0">Vyplňte jméno a příjmení.</p>
            {{ guide.fields([
                {label: 'Jméno', required: true, rule: 'S velkým počátečním písmenem.'},
                {label: 'Titul před', required: false, rule: ''},
                {label: 'Číslo člena', required: null, rule: 'Přidělí se automaticky.'},
            ]) }}
            {{ guide.notice('Tip: …') }}
        {% endblock %}
    {% endembed %}

    {% embed '@CmsBundle/admin/help/guide-step.html.twig' with {title: 'Potvrzení', icon: 'ki-outline ki-user-tick', variant: 'success'} %}
        {% block content %}…{% endblock %}
    {% endembed %}
</div>

{{ guide.part_title('Časté chybové hlášky') }}
{{ guide.errors([{message: 'Neplatný e-mail', cause: 'Chybí zavináč.', fix: 'Opravte e-mail.'}]) }}
```

### Pitfalls

- **An embedded block does not see the outer `{% import %}`** — import the macros again inside every `content` block
  that uses them. `lint:twig` does not detect it, rendering fails.
- Values marked HTML are printed with `|raw`. Pass only texts written in the template, never user data.
- States in the text use the same badge (label and class) as the list where the user sees them.
