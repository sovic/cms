# Group actions

Buttons that run an action on the rows checked in an admin data list, e.g. resolve the selected messages or switch a
flag on the selected files. A plain button (`group_action`) or a pill with a label and a tick / cross pair
(`group_toggle`) for on/off states.

| Template                                     | Shows                                                    |
|----------------------------------------------|----------------------------------------------------------|
| `templates/admin/macros/data-list.html.twig` | `group_action()` button, `group_toggle()` label + ✓ / ✗ pill |

`group_action_button()` in the same file is the older variant, a small badge link with a fixed confirmation text. Use
`group_action()` in new lists.

## Parameters

### `group_action(method, parameters, label, btn_class, title, confirm)`

| Parameter    | Type        | Default               | Description                                                      |
|--------------|-------------|-----------------------|------------------------------------------------------------------|
| `method`     | string      | —                     | API method, posted to `{api_base_url}/api/web/{method}`.          |
| `parameters` | object      | `{}`                  | Sent as `parameters` next to the checked `ids`.                   |
| `label`      | string HTML | `''`                  | Button content, icon and / or text, rendered raw.                 |
| `btn_class`  | string      | `'btn-light-primary'` | Button classes (color, `btn-icon w-25px h-25px` for icon only).   |
| `title`      | string      | `null`                | Tooltip.                                                          |
| `confirm`    | string      | `null`                | Confirmation question shown before posting.                       |

### `group_toggle(method, label, icon_class, parameters, on_title, off_title)`

| Parameter    | Type   | Default                 | Description                                                  |
|--------------|--------|-------------------------|--------------------------------------------------------------|
| `method`     | string | —                       | API method of both buttons.                                  |
| `label`      | string | —                       | Text of the pill.                                            |
| `icon_class` | string | `null`                  | Icon before the label, e.g. `'bi bi-star'`.                  |
| `parameters` | object | `{}`                    | Merged with `state: true` (✓) / `state: false` (✗).          |
| `on_title`   | string | `'{label}: zapnout'`    | Tooltip of the tick.                                         |
| `off_title`  | string | `'{label}: vypnout'`    | Tooltip of the cross.                                        |

## Usage

The list needs the checkboxes (`checkbox_all()` in the header, `checkbox(item.id)` per row) and the data-list JS, both
included by `@CmsBundle/admin/layout/data-list.html.twig`. Put the actions in the `data_list_group_actions` block:

```twig
{% extends '@CmsBundle/admin/layout/data-list.html.twig' %}
{% import '@CmsBundle/admin/macros/data-list.html.twig' as data_list %}

{% set is_group_actions_enabled = true %}

{% block data_list_group_actions %}
    {% if is_group_actions_enabled and messages is not empty %}
        <div class="d-flex flex-wrap align-items-center gap-2">
            {{ data_list.group_toggle('message/group/toggle-state', 'Vyřešeno', 'bi bi-check-circle-fill', {}, 'Vyřešeno: ano', 'Vyřešeno: ne') }}
            {{ data_list.group_toggle('file/group/toggle-state', 'Premium', 'bi bi-star', {'field': 'premium'}) }}
            <span class="ms-auto"></span>
            {{ data_list.group_action('file/group/delete', {}, '<i class="ki-outline ki-trash fs-4 p-0"></i>Smazat', 'btn-light-danger', null, 'Smazat vybrané soubory?') }}
        </div>
    {% endif %}
{% endblock %}
```

## Controller example

The API action receives `{ids: [...], parameters: {...}}` as JSON. `ids` are strings, validate them and cap their
count. A `data.message` in the success response is shown as a toast, then the page reloads.

```php
#[Route('/admin/api/web/message/group/toggle-state', name: 'admin:api:message:group-toggle-state', methods: ['POST'])]
public function groupToggleState(Request $request, EntityManagerInterface $em): JsonResponse
{
    $this->denyAccessUnlessGranted('ROLE_ADMIN');

    $data = $this->getRequestData($request);
    $state = $data['parameters']['state'] ?? null;
    if (!is_bool($state)) {
        $this->addError('invalid_state');

        return $this->sendFail();
    }
    // ... load the records by the validated ids, apply $state, flush

    $this->data['message'] = 'Změněno záznamů: ' . $count;

    return $this->sendSuccess();
}
```

## JS

`templates/admin/partials/data-list-js.html.twig` binds every `.group-action` element on `DOMContentLoaded`:

- no row checked: error toast "Nebyly vybrány žádné záznamy.",
- `data-confirm` set: `window.confirm()` first,
- posts with axios to `{api_base_url}/api/web/{data-method}`. `api_base_url` defaults to `/admin` in
  `admin/base.html.twig`.
- success: toast with `data.message`, reload (or redirect to `data.redirect`); failure: toast with the errors.
